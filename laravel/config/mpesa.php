<?php

return [
    'base_url' => env('DARAJA_BASE_URL', 'https://sandbox.safaricom.co.ke'),
    'consumer_key' => env('DARAJA_CONSUMER_KEY'),
    'consumer_secret' => env('DARAJA_CONSUMER_SECRET'),
    'shortcode' => env('DARAJA_SHORTCODE'),
    'passkey' => env('DARAJA_PASSKEY'),
    'callback_token' => env('MPESA_CALLBACK_TOKEN'),
    // The address Safaricom can reach: a tunnel to this machine while testing.
    'public_url' => env('MPESA_PUBLIC_URL', env('APP_URL')),
];
