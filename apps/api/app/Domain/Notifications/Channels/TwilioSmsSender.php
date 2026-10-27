<?php

namespace App\Domain\Notifications\Channels;

use App\Domain\Notifications\Contracts\SmsSender;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Twilio SMS adapter (provider-agnostic contract; swap for a local Egyptian vendor).
 *
 * Reports delivery from the provider response only. A local log adapter is used until
 * real credentials exist, and the SOS path asserts that "not configured" never becomes
 * "delivered".
 */
class TwilioSmsSender implements SmsSender
{
    public function __construct(
        private readonly ?string $sid,
        private readonly ?string $token,
        private readonly ?string $from,
    ) {}

    public function send(string $phone, string $message, string $purpose): array
    {
        if (! $this->sid || ! $this->token || ! $this->from) {
            Log::warning('sms.twilio_not_configured', ['purpose' => $purpose]);

            return ['provider' => 'twilio', 'reference' => null, 'delivered' => false];
        }

        try {
            $response = Http::asForm()
                ->withBasicAuth($this->sid, $this->token)
                ->timeout(10)
                ->post("https://api.twilio.com/2010-04-01/Accounts/{$this->sid}/Messages.json", [
                    'From' => $this->from,
                    'To' => $phone,
                    'Body' => $message,
                ]);

            return [
                'provider' => 'twilio',
                'reference' => $response->json('sid'),
                // Twilio accepting the message is not proof of handset delivery;
                // it is still the provider's acknowledgement, not ours.
                'delivered' => $response->successful() && $response->json('status') !== 'failed',
            ];
        } catch (\Throwable $e) {
            Log::error('sms.twilio_failed', ['error' => $e->getMessage()]);

            return ['provider' => 'twilio', 'reference' => null, 'delivered' => false];
        }
    }
}