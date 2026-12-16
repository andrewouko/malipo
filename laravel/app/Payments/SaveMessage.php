<?php

namespace App\Payments;

use App\Jobs\ProcessMpesaMessage;
use App\Models\MpesaMessage;
use Illuminate\Support\Facades\DB;

/** Saves each callback once, and queues the work only for the first copy. */
class SaveMessage
{
    public function handle(StkCallback $callback, array $payload): void
    {
        DB::transaction(function () use ($callback, $payload) {
            $message = MpesaMessage::createOrFirst([
                'checkout_request_id' => $callback->checkoutRequestId,
            ], [
                'payload' => $payload,
            ]);

            if ($message->wasRecentlyCreated) {
                ProcessMpesaMessage::dispatch($message->id);
            }
        });
    }
}
