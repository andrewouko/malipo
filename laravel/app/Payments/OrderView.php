<?php

namespace App\Payments;

use App\Enums\MessageStatus;
use App\Models\Order;

/** The one JSON shape the page gets for an order: from GET /api/orders/{id}, the "Check status" button and the SSE stream. */
class OrderView
{
    public static function of(Order $order): array
    {
        $request = $order->paymentRequests()->latest('id')->first();

        return [
            'id' => $order->id,
            'reference' => $order->reference,
            'amount' => $order->amount,
            'status' => $order->status->value,
            'payment' => $request ? [
                'status' => $request->status->value,
                'receipt' => $request->receipt,
                'review' => $request->message?->status === MessageStatus::NeedsReview ? $request->message->review_reason : null,
                'description' => $request->message?->callback()->description,
            ] : null,
        ];
    }
}
