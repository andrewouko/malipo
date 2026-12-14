<?php

namespace App\Jobs;

use App\Payments\ProcessMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessMpesaMessage implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $messageId) {}

    public function handle(ProcessMessage $process): void
    {
        $process->handle($this->messageId);
    }
}
