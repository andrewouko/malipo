<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->unsignedInteger('amount'); // whole shillings
            $table->string('status')->default('unpaid');
            $table->timestamps();
        });

        // One row each time we ask a phone to pay. An order can have several: people cancel and try again.
        Schema::create('payment_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->string('checkout_request_id')->unique(); // Safaricom's ID for this request
            $table->string('phone');
            $table->unsignedInteger('amount');
            $table->string('status')->default('waiting');
            $table->string('receipt')->nullable()->unique(); // the M-Pesa code, once paid
            $table->timestamps();
        });

        // The inbox: every callback, saved before anything else happens.
        Schema::create('mpesa_messages', function (Blueprint $table) {
            $table->id();
            $table->string('checkout_request_id')->unique();
            $table->jsonb('payload');
            $table->string('status')->default('waiting');
            $table->string('review_reason')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mpesa_messages');
        Schema::dropIfExists('payment_requests');
        Schema::dropIfExists('orders');
    }
};
