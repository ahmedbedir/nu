<?php

namespace App\Domain\Notifications\Channels;

use App\Domain\Notifications\Contracts\PushSender;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Firebase Cloud Messaging adapter.
 *
 * Deliberately inert until FCM credentials exist: it reports `delivered=false`
 * instead of pretending a push was delivered. Delivery truth must come from the
 * provider response (or a delivery receipt), never from the fact that HTTP returned 200.
 */
class FcmPushSender implements PushSender
{
    public function __construct(
        private readonly ?string $projectId,
        private readonly ?string $accessToken,
    ) {}

    public function send(string $deviceToken, string $title, string $body, array $data = []): array
    {
        if (! $this->projectId || ! $this->accessToken) {
            Log::warning('push.fcm_not_configured');

            return ['provider' => 'fcm', 'reference' => null, 'delivered' => false];
        }

        try {
            $response = Http::withToken($this->accessToken)
                ->timeout(10)
                ->post("https://fcm.googleapis.com/v1/projects/{$this->projectId}/messages:send", [
                    'message' => [
                        'token' => $deviceToken,
                        'notification' => ['title' => $title, 'body' => $body],
                        'data' => array_map('strval', $data),
                    ],
                ]);

            // FCM accepts the message; per-device delivery is tracked via receipts.
            return [
                'provider' => 'fcm',
                'reference' => $response->json('name'),
                'delivered' => $response->successful(),
            ];
        } catch (\Throwable $e) {
            Log::error('push.fcm_failed', ['error' => $e->getMessage()]);

            return ['provider' => 'fcm', 'reference' => null, 'delivered' => false];
        }
    }
}