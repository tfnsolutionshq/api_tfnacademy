<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Setting;
use App\Services\WhatsApp\WhatsAppSender;

/**
 * Integration on/off switches (admin spec section 12). Keys and passwords stay in `.env`: only the switch and
 * whether credentials are present are ever exposed.
 */
final class Integrations
{
    /**
     * @var array<string, array{label: string, default: bool, effect: string}>
     */
    public const ALL = [
        'paystack' => ['label' => 'Paystack', 'default' => true, 'effect' => 'Off stops new online checkouts. Payments already made are still recorded.'],
        'flutterwave' => ['label' => 'Flutterwave', 'default' => false, 'effect' => 'Saved only: not connected.'],
        'zoom' => ['label' => 'Zoom', 'default' => false, 'effect' => 'Saved only: not connected.'],
        'google_meet' => ['label' => 'Google Meet', 'default' => false, 'effect' => 'Saved only: not connected.'],
        'whatsapp' => ['label' => 'WhatsApp Business', 'default' => false, 'effect' => 'Off skips WhatsApp messages. No provider is connected yet.'],
        'smtp' => ['label' => 'SMTP email', 'default' => true, 'effect' => 'Saved only: email keeps being sent.'],
    ];

    public static function enabled(string $name): bool
    {
        return (bool) Setting::getValue("integrations.{$name}", self::ALL[$name]['default']);
    }

    public static function configured(string $name): bool
    {
        return match ($name) {
            'paystack' => trim((string) config('tfn.paystack.secret_key')) !== '',
            'smtp' => config('mail.default') === 'smtp' && trim((string) config('mail.mailers.smtp.host')) !== '',
            'whatsapp' => app(WhatsAppSender::class)->configured(),
            default => false,
        };
    }
}
