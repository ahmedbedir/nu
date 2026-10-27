<?php

namespace App\Domain\Financials\Services;

use App\Domain\Financials\Contracts\PaymentGateway;
use App\Domain\Financials\Services\PaymentWebhookService;
use App\Models\Invoice;
use App\Models\PaymentIntent;
use Illuminate\Http\Request;

/**
 * Paymob-style gateway adapter contract.
 *
 * Signature verification is HMAC over the received payload with the account's key.
 * Without configured credentials every verification returns false, so an unverified
 * webhook can never settle money. This is intentional: failing closed, not open.
 */
class PaymobGateway implements PaymentGateway
{
    public function __construct(private readonly ?string $hmacSecret) {}

    public function createIntent(array $payload): array
    {
        if (! $this->hmacSecret) {
            return ['ok' => false, 'reason' => 'gateway_not_configured'];
        }

        // Real integration requires the merchant keys and order/payment-key handshake.
        return ['ok' => false, 'reason' => 'gateway_integration_pending_signed_credentials'];
    }

    public function verifySignature(string $rawBody, array $headers): bool
    {
        if (! $this->hmacSecret) {
            return false;
        }

        $provided = $headers['X-Paymob-Signature'] ?? $headers['x-paymob-signature'] ?? null;

        if (! is_string($provided) || $provided === '') {
            return false;
        }

        $expected = hash_hmac('sha512', $rawBody, $this->hmacSecret);

        return hash_equals($expected, $provided);
    }
}