<?php

namespace App\Models;

use App\Enums\RequestStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PaymentRequest extends Model
{
    protected $guarded = [];

    protected $attributes = ['status' => 'waiting'];

    protected $casts = ['status' => RequestStatus::class, 'amount' => 'integer'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function message(): HasOne
    {
        return $this->hasOne(MpesaMessage::class, 'checkout_request_id', 'checkout_request_id');
    }
}
