<?php

namespace App\Payments;

use App\Enums\MessageStatus;
use App\Enums\OrderStatus;
use App\Enums\RequestStatus;
use App\Models\MpesaMessage;
use App\Models\PaymentRequest;
use Illuminate\Support\Facades\DB;

/** Turns one saved callback into a paid order, or sends it to a person. */
class ProcessMessage
{
    public function handle(int $messageId): void
    {
        DB::transaction(function () use ($messageId) {
            // a message that isn't waiting is left alone, so running twice changes nothing
            $message = MpesaMessage::lockForUpdate()->findOrFail($messageId);
            if ($message->status !== MessageStatus::Waiting) {
                return;
            }
            $callback = $message->callback();
            
            $request = PaymentRequest::where('checkout_request_id', $callback->checkoutRequestId)->lockForUpdate()->first();

            // request does not exist
            if (! $request) {
                $message->update(['status' => MessageStatus::NeedsReview, 'review_reason' => 'No payment request found for this checkout_request_id']);

                return;
            }

            // callback shows a failed payment
            if($callback->paid === false) {
                $request->update(['status' => RequestStatus::Failed]);
                $message->update(['status' => MessageStatus::Done]);
                return;
            }

            // unknown request, different amount, or an order that is already paid: needs_review, with a reason
            if ($request->amount !== $callback->amount) {
                $message->update(['status' => MessageStatus::NeedsReview, 'review_reason' => 'Amount mismatch']);
                return;
            }

            $order = $request->order()->lockForUpdate()->first();
            if($order->status === OrderStatus::Paid) {
                $message->update(['status' => MessageStatus::NeedsReview, 'review_reason' => 'Order is already paid']);
                return;
            }

            $request->update(['status' => RequestStatus::Paid, 'receipt' => $callback->receipt]);
            $order->update(['status' => OrderStatus::Paid]);
            $message->update(['status' => MessageStatus::Done]);
        });
    }
}
