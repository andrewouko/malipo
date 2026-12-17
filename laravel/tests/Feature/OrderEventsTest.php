<?php

namespace Tests\Feature;

use Tests\TestCase;

class OrderEventsTest extends TestCase
{
    /** The events in an SSE body, as [name, decoded data] pairs. */
    private function events(string $body): array
    {
        preg_match_all('/^event: (.+)\ndata: (.+)$/m', $body, $m, PREG_SET_ORDER);

        return array_map(fn ($e) => [$e[1], json_decode($e[2], true) ?? $e[2]], $m);
    }

    public function test_a_finished_order_gets_its_state_once_and_the_stream_ends(): void
    {
        $order = $this->order();
        $this->requestPayment($order);
        $order->update(['status' => 'paid']);
        config(['mpesa.stream_seconds' => 30]); // must end at once anyway: nothing more can change

        $started = microtime(true);
        $events = $this->events($this->get("/api/orders/{$order->id}/events")->assertOk()->streamedContent());

        $this->assertCount(1, $events, 'exactly one event, and no </stream> marker');
        $this->assertSame('status', $events[0][0]);
        $this->assertSame('paid', $events[0][1]['status']);
        $this->assertLessThan(1, microtime(true) - $started, 'a finished order must not wait out the time limit');
    }

    public function test_a_waiting_order_gets_its_current_state_first(): void
    {
        $order = $this->order();
        $this->requestPayment($order);
        config(['mpesa.stream_seconds' => 0]); // time limit reached at once: one event, then close

        $events = $this->events($this->get("/api/orders/{$order->id}/events")->streamedContent());

        $this->assertCount(1, $events);
        $this->assertSame(['status', 'waiting'], [$events[0][0], $events[0][1]['payment']['status']]);
    }

    public function test_a_failed_payment_is_final_too(): void
    {
        $order = $this->order();
        $this->requestPayment($order)->update(['status' => 'failed']);
        config(['mpesa.stream_seconds' => 30]);

        $started = microtime(true);
        $events = $this->events($this->get("/api/orders/{$order->id}/events")->streamedContent());

        $this->assertCount(1, $events);
        $this->assertLessThan(1, microtime(true) - $started);
    }

    public function test_a_waiting_order_stays_open_until_the_time_limit(): void
    {
        // Proves the loop runs: a crash or a wrong "final" check would end the stream at once.
        $order = $this->order();
        $this->requestPayment($order);
        config(['mpesa.stream_seconds' => 2]);

        $started = microtime(true);
        $events = $this->events($this->get("/api/orders/{$order->id}/events")->streamedContent());

        $this->assertCount(1, $events, 'nothing changed, so nothing more was sent');
        $this->assertGreaterThanOrEqual(2, microtime(true) - $started, 'the stream ended before its time limit');
    }

    public function test_a_retry_after_a_cancel_is_not_final(): void
    {
        // The OLD request's message is Done, but the NEW request is waiting: the stream must stay open.
        $order = $this->order();
        $this->requestPayment($order, 'ws_CO_1')->update(['status' => 'failed']);
        \App\Models\MpesaMessage::create(['checkout_request_id' => 'ws_CO_1', 'payload' => $this->cancelledPayload('ws_CO_1'), 'status' => 'done']);
        $this->requestPayment($order, 'ws_CO_2');
        config(['mpesa.stream_seconds' => 2]);

        $started = microtime(true);
        $this->get("/api/orders/{$order->id}/events")->streamedContent();

        $this->assertGreaterThanOrEqual(2, microtime(true) - $started, 'a waiting retry was treated as finished');
    }
}
