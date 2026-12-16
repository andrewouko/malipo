<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Try the sandbox from the terminal: php artisan mpesa:pay 0708374149 10
Artisan::command('mpesa:pay {phone} {amount}', function (string $phone, int $amount, \App\Payments\RequestPayment $requestPayment) {
    $order = \App\Models\Order::create(['reference' => 'ORD-'.strtoupper(\Illuminate\Support\Str::random(6)), 'amount' => $amount]);
    $paymentRequest = $requestPayment->handle($order, $phone);
    $this->info("Order {$order->reference}: prompt sent, CheckoutRequestID {$paymentRequest->checkout_request_id}");
})->purpose('Create an order and send an M-Pesa prompt for it');
