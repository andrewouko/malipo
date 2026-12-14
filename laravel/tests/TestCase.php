<?php

namespace Tests;

use App\Models\Order;
use App\Models\PaymentRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function requestPayment(Order $order, string $checkoutRequestId = 'ws_CO_1'): PaymentRequest
    {
        return $order->paymentRequests()->create([
            'checkout_request_id' => $checkoutRequestId,
            'phone' => '254700000000',
            'amount' => $order->amount,
        ]);
    }

    protected function order(string $reference = 'A17', int $amount = 2000): Order
    {
        return Order::create(['reference' => $reference, 'amount' => $amount]);
    }

    /** The JSON Safaricom sends when a customer pays. */
    protected function paidPayload(string $checkoutRequestId = 'ws_CO_1', int $amount = 2000, string $receipt = 'TEST000001'): array
    {
        return ['Body' => ['stkCallback' => [
            'MerchantRequestID' => 'made-up-1',
            'CheckoutRequestID' => $checkoutRequestId,
            'ResultCode' => 0,
            'ResultDesc' => 'The service request is processed successfully.',
            'CallbackMetadata' => ['Item' => [
                ['Name' => 'Amount', 'Value' => $amount],
                ['Name' => 'MpesaReceiptNumber', 'Value' => $receipt],
                ['Name' => 'TransactionDate', 'Value' => 20261214170000],
                ['Name' => 'PhoneNumber', 'Value' => 254700000000],
            ]],
        ]]];
    }

    protected function cancelledPayload(string $checkoutRequestId = 'ws_CO_1'): array
    {
        return ['Body' => ['stkCallback' => [
            'MerchantRequestID' => 'made-up-1',
            'CheckoutRequestID' => $checkoutRequestId,
            'ResultCode' => 1032,
            'ResultDesc' => 'Request cancelled by user',
        ]]];
    }
}
