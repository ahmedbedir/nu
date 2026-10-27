<?php
namespace App\Domain\Notifications\Contracts;
interface WhatsAppSender
{
    /** @return array{provider:string,reference:?string,delivered:bool} */
    public function sendTemplate(string $phone, string $template, array $variables = []): array;
}