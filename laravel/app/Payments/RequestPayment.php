<?php

namespace App\Payments;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\PaymentRequest;
use InvalidArgumentException;

/** Sends the "approve this payment" prompt to a phone, and remembers the request so its callback can be matched. */
class RequestPayment
{
    public function __construct(private Daraja $daraja, private PublicUrl $publicUrl) {}

    public function handle(Order $order, string $phone): PaymentRequest
    {
        if ($order->status === OrderStatus::Paid) {
            throw new InvalidArgumentException('This order is already paid');
        }
        $phone = self::normalisePhone($phone);

        $callbackUrl = $this->publicUrl->get().'/api/mpesa/'.config('mpesa.callback_token').'/stk-callback';
        $checkoutRequestId = $this->daraja->stkPush($phone, $order->amount, $order->reference, $callbackUrl);

        // Saved after Safaricom accepts, keyed by its ID. A callback that beats this insert finds no request
        // and goes to needs_review, so nothing is lost.
        return $order->paymentRequests()->create([
            'checkout_request_id' => $checkoutRequestId,
            'phone' => $phone,
            'amount' => $order->amount,
        ]);
    }

    /** 0712 345 678, +254712345678 and 254712345678 all become 254712345678. */
    public static function normalisePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);
        $digits = match (true) {
            str_starts_with($digits, '254') => $digits,
            str_starts_with($digits, '0') => '254'.substr($digits, 1),
            default => '254'.$digits,
        };
        if (! preg_match('/^254[17]\d{8}$/', $digits)) {
            throw new InvalidArgumentException('Not a Kenyan mobile number');
        }

        return $digits;
    }
}
