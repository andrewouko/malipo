<?php

namespace App\Models;

use App\Enums\MessageStatus;
use App\Payments\StkCallback;
use Illuminate\Database\Eloquent\Model;

class MpesaMessage extends Model
{
    protected $guarded = [];

    protected $attributes = ['status' => 'waiting'];

    protected $casts = ['status' => MessageStatus::class, 'payload' => 'array'];

    public function callback(): StkCallback
    {
        return StkCallback::fromPayload($this->payload);
    }
}
