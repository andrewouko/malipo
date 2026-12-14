<?php

namespace Tests\Feature;

use App\Enums\MessageStatus;
use App\Enums\OrderStatus;
use App\Enums\RequestStatus;
use App\Models\MpesaMessage;
use App\Payments\ProcessMessage;
use Tests\TestCase;

class ProcessMessageTest extends TestCase
{
    private function process(array $payload): MpesaMessage
    {
        $message = MpesaMessage::create([
            'checkout_request_id' => $payload['Body']['stkCallback']['CheckoutRequestID'],
            'payload' => $payload,
        ]);
        app(ProcessMessage::class)->handle($message->id);

        return $message->refresh();
    }

    public function test_a_payment_marks_the_order_paid(): void
    {
        $order = $this->order();
        $request = $this->requestPayment($order);

        $message = $this->process($this->paidPayload());

        $this->assertSame(MessageStatus::Done, $message->status);
        $this->assertSame(OrderStatus::Paid, $order->refresh()->status);
        $this->assertSame(RequestStatus::Paid, $request->refresh()->status);
        $this->assertSame('TEST000001', $request->receipt);
    }

    public function test_processing_the_same_message_twice_changes_nothing(): void
    {
        $order = $this->order();
        $this->requestPayment($order);

        $message = $this->process($this->paidPayload());
        app(ProcessMessage::class)->handle($message->id);

        $this->assertSame(MessageStatus::Done, $message->refresh()->status);
        $this->assertSame(OrderStatus::Paid, $order->refresh()->status);
    }

    public function test_a_cancelled_payment_leaves_the_order_unpaid(): void
    {
        $order = $this->order();
        $request = $this->requestPayment($order);

        $message = $this->process($this->cancelledPayload());

        $this->assertSame(MessageStatus::Done, $message->status);
        $this->assertSame(RequestStatus::Failed, $request->refresh()->status);
        $this->assertSame(OrderStatus::Unpaid, $order->refresh()->status);
    }

    public function test_a_different_amount_goes_to_a_person(): void
    {
        $order = $this->order(amount: 2000);
        $this->requestPayment($order);

        $message = $this->process($this->paidPayload(amount: 200));

        $this->assertSame(MessageStatus::NeedsReview, $message->status);
        $this->assertNotEmpty($message->review_reason);
        $this->assertSame(OrderStatus::Unpaid, $order->refresh()->status);
    }

    public function test_a_payment_we_never_asked_for_goes_to_a_person(): void
    {
        $message = $this->process($this->paidPayload('ws_CO_unknown'));

        $this->assertSame(MessageStatus::NeedsReview, $message->status);
        $this->assertNotEmpty($message->review_reason);
    }

    public function test_paying_twice_for_one_order_goes_to_a_person(): void
    {
        $order = $this->order();
        $this->requestPayment($order, 'ws_CO_1');
        $this->requestPayment($order, 'ws_CO_2');

        $this->process($this->paidPayload('ws_CO_1', receipt: 'TEST000001'));
        $second = $this->process($this->paidPayload('ws_CO_2', receipt: 'TEST000002'));

        $this->assertSame(MessageStatus::NeedsReview, $second->status);
        $this->assertSame(OrderStatus::Paid, $order->refresh()->status);
    }
}
