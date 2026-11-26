<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

/**
 * Boundary for a WhatsApp provider. None is connected yet (see {@see NullWhatsAppSender}).
 */
interface WhatsAppSender
{
    public function configured(): bool;

    public function send(string $phone, string $text): void;
}
