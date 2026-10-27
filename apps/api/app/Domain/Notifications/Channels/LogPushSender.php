<?php
namespace App\Domain\Notifications\Channels;
use App\Domain\Notifications\Contracts\PushSender;
use Illuminate\Support\Facades\Log;
class LogPushSender implements PushSender
{
    public function send(string $deviceToken, string $title, string $body, array $data = []): array
    {
        Log::info('push.dev_outbox', ['token_hash' => hash('sha256', $deviceToken), 'title' => $title, 'data' => $data]);
        return ['provider' => 'log', 'reference' => null, 'delivered' => false];
    }
}