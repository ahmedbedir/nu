<?php
namespace App\Domain\Financials\Contracts;
interface PaymentGateway
{
    /** Create a payment intent at the provider. */
    public function createIntent(array $payload): array;
    /** Verify an inbound webhook signature. Never trust an unverified payload. */
    public function verifySignature(string $rawBody, array $headers): bool;
}