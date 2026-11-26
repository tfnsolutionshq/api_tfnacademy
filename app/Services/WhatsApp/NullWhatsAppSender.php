<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use RuntimeException;

final class NullWhatsAppSender implements WhatsAppSender
{
    public function configured(): bool
    {
        return false;
    }

    public function send(string $phone, string $text): void
    {
        throw new RuntimeException('No WhatsApp provider is connected.');
    }
}
