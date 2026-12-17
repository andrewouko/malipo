<?php

namespace App\Payments;

use App\Models\Order;
use App\Enums\RequestStatus;

/** "Check status": asks Safaricom about a payment still waiting, and feeds a FAILED answer into the inbox. */
class CheckOrder
{
    public function __construct(private Daraja $daraja, private SaveMessage $save) {}

    /** What Safaricom said: null (nothing to ask), 'processing', 'confirmed' (paid, receipt to come) or 'failed'. */
    public function handle(Order $order): ?string
    {
        $request = $order->paymentRequests()->latest('id')->first();
        if (! $request || $request->status !== RequestStatus::Waiting) {
            return null;
        }

        $answer = $this->daraja->stkQuery($request->checkout_request_id);

        if (! isset($answer['ResultCode'])) {
            return 'processing';
        }

        if ((int) $answer['ResultCode'] === 0) {
            return 'confirmed';
        }

        // Only these codes are final failures (insufficient balance, expired, cancelled, unreachable, wrong PIN).
        // Anything else, such as 4999 "still under processing", may still complete, so record nothing.
        if (! in_array((int) $answer['ResultCode'], [1, 1019, 1032, 1037, 2001], true)) {
            return 'processing';
        }

        $payload = [
            'Body' => [
                'stkCallback' => [
                    'MerchantRequestID' => $answer['MerchantRequestID'] ?? null,
                    'CheckoutRequestID' => $request->checkout_request_id,
                    'ResultCode' => (int) $answer['ResultCode'],
                    'ResultDesc' => $answer['ResultDesc'] ?? null,
                ],
            ],
        ];
        $this->save->handle(StkCallback::fromPayload($payload), $payload);

        return 'failed';
    }
}
