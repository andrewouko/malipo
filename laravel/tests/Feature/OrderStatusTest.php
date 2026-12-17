<?php

namespace Tests\Feature;

use App\Enums\MessageStatus;
use App\Models\MpesaMessage;
use App\Payments\ProcessMessage;
use App\Payments\StkCallback;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrderStatusTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['mpesa.base_url' => 'https://daraja.test', 'mpesa.shortcode' => '174379', 'mpesa.passkey' => 'passkey']);
    }

    /** Daraja's answer to "what happened to this push?" */
    private function fakeQuery(array $answer): void
    {
        Http::fake([
            'daraja.test/oauth/*' => Http::response(['access_token' => 'tok', 'expires_in' => '3599']),
            'daraja.test/mpesa/stkpushquery/*' => Http::response($answer),
        ]);
    }

    private function receive(array $payload): void
    {
        $message = MpesaMessage::create(['checkout_request_id' => StkCallback::fromPayload($payload)->checkoutRequestId, 'payload' => $payload]);
        app(ProcessMessage::class)->handle($message->id);
    }

    // GET /api/orders/{id}

    public function test_a_new_order_has_no_payment_yet(): void
    {
        $order = $this->order('A17', 2000);

        $this->getJson("/api/orders/{$order->id}")->assertOk()->assertExactJson([
            'id' => $order->id, 'reference' => 'A17', 'amount' => 2000, 'status' => 'unpaid', 'payment' => null,
        ]);
    }

    public function test_a_paid_order_shows_its_receipt(): void
    {
        $order = $this->order();
        $this->requestPayment($order);
        $this->receive($this->paidPayload());

        $this->getJson("/api/orders/{$order->id}")->assertOk()->assertJson([
            'status' => 'paid',
            'payment' => ['status' => 'paid', 'receipt' => 'TEST000001', 'review' => null],
        ]);
    }

    public function test_a_cancelled_payment_says_why(): void
    {
        $order = $this->order();
        $this->requestPayment($order);
        $this->receive($this->cancelledPayload());

        $this->getJson("/api/orders/{$order->id}")->assertJson([
            'status' => 'unpaid',
            'payment' => ['status' => 'failed', 'description' => 'Request cancelled by user'],
        ]);
    }

    public function test_a_payment_under_review_is_not_shown_as_still_waiting(): void
    {
        $order = $this->order('A17', 200);
        $this->requestPayment($order);
        $this->receive($this->paidPayload(amount: 2000)); // paid the wrong amount

        $review = $this->getJson("/api/orders/{$order->id}")->json('payment.review');
        $this->assertNotEmpty($review);
    }

    public function test_only_the_latest_request_counts(): void
    {
        $order = $this->order();
        $this->requestPayment($order, 'ws_CO_1');
        $this->receive($this->cancelledPayload('ws_CO_1'));
        $this->requestPayment($order, 'ws_CO_2'); // tried again

        $this->getJson("/api/orders/{$order->id}")->assertJson(['payment' => ['status' => 'waiting']]);
    }

    // POST /api/orders/{id}/check

    public function test_safaricom_saying_cancelled_records_it_through_the_inbox(): void
    {
        $order = $this->order();
        $this->requestPayment($order);
        $this->fakeQuery(['ResponseCode' => '0', 'CheckoutRequestID' => 'ws_CO_1', 'ResultCode' => '1032', 'ResultDesc' => 'Request cancelled by user']);

        $this->postJson("/api/orders/{$order->id}/check")->assertOk()->assertJson([
            'safaricom' => 'failed',
            'status' => 'unpaid',
            'payment' => ['status' => 'failed'],          // the test queue runs jobs at once
        ]);
        $this->assertSame(MessageStatus::Done, MpesaMessage::sole()->status);
    }

    public function test_safaricom_saying_paid_records_nothing_and_waits_for_the_receipt(): void
    {
        $order = $this->order();
        $this->requestPayment($order);
        $this->fakeQuery(['ResponseCode' => '0', 'CheckoutRequestID' => 'ws_CO_1', 'ResultCode' => '0', 'ResultDesc' => 'The service request is processed successfully.']);

        $this->postJson("/api/orders/{$order->id}/check")->assertJson(['safaricom' => 'confirmed', 'status' => 'unpaid']);
        $this->assertSame(0, MpesaMessage::count());   // the real callback, with the receipt, must still be able to land
    }

    public function test_still_processing_changes_nothing(): void
    {
        $order = $this->order();
        $this->requestPayment($order);
        $this->fakeQuery(['requestId' => 'ws_CO_1', 'errorCode' => '500.001.1001', 'errorMessage' => 'The transaction is being processed']);

        $this->postJson("/api/orders/{$order->id}/check")->assertJson(['safaricom' => 'processing', 'payment' => ['status' => 'waiting']]);
        $this->assertSame(0, MpesaMessage::count());
    }

    public function test_a_non_zero_code_that_is_still_processing_records_nothing(): void
    {
        // Seen live on 17 Dec: Safaricom answers ResultCode 4999 while the push is still open.
        $order = $this->order();
        $this->requestPayment($order);
        $this->fakeQuery(['ResponseCode' => '0', 'CheckoutRequestID' => 'ws_CO_1', 'ResultCode' => '4999', 'ResultDesc' => 'The transaction is still under processing']);

        $this->postJson("/api/orders/{$order->id}/check")->assertJson(['safaricom' => 'processing', 'payment' => ['status' => 'waiting']]);
        $this->assertSame(0, MpesaMessage::count());
    }

    public function test_an_unknown_code_is_never_taken_as_final(): void
    {
        $order = $this->order();
        $this->requestPayment($order);
        $this->fakeQuery(['ResponseCode' => '0', 'CheckoutRequestID' => 'ws_CO_1', 'ResultCode' => '7777', 'ResultDesc' => 'Something new']);

        $this->postJson("/api/orders/{$order->id}/check")->assertJson(['safaricom' => 'processing']);
        $this->assertSame(0, MpesaMessage::count());
    }

    public function test_a_finished_payment_is_not_asked_about(): void
    {
        $order = $this->order();
        $this->requestPayment($order);
        $this->receive($this->paidPayload());
        Http::fake();

        $this->postJson("/api/orders/{$order->id}/check")->assertJson(['safaricom' => null, 'status' => 'paid']);
        Http::assertNothingSent();
    }
}
