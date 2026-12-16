<?php

namespace App\Payments;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Talks to Safaricom's Daraja API: asks a phone to pay, and asks what happened to a request. */
class Daraja
{
    /** Ask the phone to approve a payment. Returns Safaricom's ID for the request (CheckoutRequestID). */
    public function stkPush(string $phone, int $amount, string $reference, string $callbackUrl): string
    {
        [$timestamp, $password] = $this->password();

        $response = $this->api()->post('/mpesa/stkpush/v1/processrequest', [
            'BusinessShortCode' => config('mpesa.shortcode'),
            'Password' => $password,
            'Timestamp' => $timestamp,
            'TransactionType' => 'CustomerPayBillOnline',
            'Amount' => $amount,
            'PartyA' => $phone,
            'PartyB' => config('mpesa.shortcode'),
            'PhoneNumber' => $phone,
            'CallBackURL' => $callbackUrl,
            'AccountReference' => $reference,
            'TransactionDesc' => "Order {$reference}",
        ]);

        // ResponseCode "0" means Safaricom sent the prompt; it says nothing yet about whether the customer pays.
        if ($response->failed() || $response->json('ResponseCode') !== '0') {
            throw new RuntimeException('STK push refused: '.($response->json('errorMessage') ?? $response->json('ResponseDescription') ?? $response->status()));
        }

        return $response->json('CheckoutRequestID');
    }

    /** Ask Safaricom what happened to a request, for when its callback never arrives. Returns the raw answer. */
    public function stkQuery(string $checkoutRequestId): array
    {
        [$timestamp, $password] = $this->password();

        return $this->api()->post('/mpesa/stkpushquery/v1/query', [
            'BusinessShortCode' => config('mpesa.shortcode'),
            'Password' => $password,
            'Timestamp' => $timestamp,
            'CheckoutRequestID' => $checkoutRequestId,
        ])->json() ?? [];
    }

    private function api(): PendingRequest
    {
        return Http::baseUrl(config('mpesa.base_url'))->withToken($this->token())->acceptJson()->timeout(15);
    }

    /** Tokens last an hour; keep one for 55 minutes so every request doesn't fetch a new one. */
    private function token(): string
    {
        return Cache::remember('daraja.token', now()->addMinutes(55), function () {
            $response = Http::baseUrl(config('mpesa.base_url'))
                ->withBasicAuth((string) config('mpesa.consumer_key'), (string) config('mpesa.consumer_secret'))
                ->timeout(15)
                ->get('/oauth/v1/generate', ['grant_type' => 'client_credentials']);

            if ($response->failed() || ! $response->json('access_token')) {
                throw new RuntimeException('Daraja login failed: HTTP '.$response->status());
            }

            return $response->json('access_token');
        });
    }

    /** Daraja's password: base64 of shortcode + passkey + timestamp (Nairobi time, YmdHis). */
    private function password(): array
    {
        $timestamp = now('Africa/Nairobi')->format('YmdHis');

        return [$timestamp, base64_encode(config('mpesa.shortcode').config('mpesa.passkey').$timestamp)];
    }
}
