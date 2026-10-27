<?php
namespace App\Domain\Notifications\Contracts;
interface PushSender
{
    /** @return array{provider:string,reference:?string,delivered:bool} */
    public function send(string $deviceToken, string $title, string $body, array $data = []): array;
}