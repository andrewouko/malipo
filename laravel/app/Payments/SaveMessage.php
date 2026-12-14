<?php

namespace App\Payments;

use App\Jobs\ProcessMpesaMessage;
use App\Models\MpesaMessage;
use LogicException;

/** Saves each callback once, and queues the work only for the first copy. */
class SaveMessage
{
    public function handle(StkCallback $callback, array $payload): void
    {
        // TODO (Andrew). The rule: two copies arriving together must leave one row and one job.
        // Hint: let the database decide, not an "is it there?" check. Look up createOrFirst().
        throw new LogicException('TODO: SaveMessage');
    }
}
