<?php

namespace App\Payments;

use InvalidArgumentException;

/** What Safaricom tells us about one payment request, taken out of its nested JSON. */
final readonly class StkCallback
{
    private function __construct(
        public string $checkoutRequestId,
        public bool $paid,
        public string $description,
        public ?int $amount,
        public ?string $receipt,
    ) {}

    public static function fromPayload(array $payload): self
    {
        $body = $payload['Body']['stkCallback'] ?? null;
        if (! is_array($body) || ! is_string($body['CheckoutRequestID'] ?? null) || ! isset($body['ResultCode'])) {
            throw new InvalidArgumentException('Not an STK callback');
        }
        $items = array_column($body['CallbackMetadata']['Item'] ?? [], 'Value', 'Name');

        return new self(
            checkoutRequestId: $body['CheckoutRequestID'],
            paid: (int) $body['ResultCode'] === 0,
            description: (string) ($body['ResultDesc'] ?? ''),
            amount: isset($items['Amount']) ? (int) $items['Amount'] : null,
            receipt: $items['MpesaReceiptNumber'] ?? null,
        );
    }
}
