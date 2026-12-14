<?php

namespace App\Payments;

use App\Enums\MessageStatus;
use App\Enums\OrderStatus;
use App\Enums\RequestStatus;
use App\Models\MpesaMessage;
use App\Models\PaymentRequest;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Turns one saved callback into a paid order, or sends it to a person. */
class ProcessMessage
{
    public function handle(int $messageId): void
    {
        // TODO (Andrew). The rules:
        //  - everything happens in one transaction, with the rows locked
        //  - a message that isn't waiting is left alone, so running twice changes nothing
        //  - payment failed: mark the request failed; the order stays unpaid
        //  - unknown request, different amount, or an order that is already paid: needs_review, with a reason
        //  - otherwise: the request is paid (keep the receipt), the order is paid, the message is done
        throw new LogicException('TODO: ProcessMessage');
    }
}
