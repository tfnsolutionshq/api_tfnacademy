<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\IntegrationCategory;
use App\Models\Setting;
use App\Services\WhatsApp\WhatsAppSender;
use Illuminate\Support\Str;

/**
 * The built-in integrations and their on/off switches (admin spec section 12). The app takes their credentials
 * from `.env`; keys saved through the admin API are stored encrypted and are not used yet.
 */
final class Integrations
{
    /**
     * @var array<string, array{label: string, category: IntegrationCategory, default: bool, effect: string}>
     */
    public const ALL = [
        'paystack' => ['label' => 'Paystack', 'category' => IntegrationCategory::Payment, 'default' => true, 'effect' => 'Off stops new online checkouts. Payments already made are still recorded.'],
        'flutterwave' => ['label' => 'Flutterwave', 'category' => IntegrationCategory::Payment, 'default' => false, 'effect' => 'Saved only: not connected.'],
        'zoom' => ['label' => 'Zoom', 'category' => IntegrationCategory::Video, 'default' => false, 'effect' => 'Saved only: not connected.'],
        'google_meet' => ['label' => 'Google Meet', 'category' => IntegrationCategory::Video, 'default' => false, 'effect' => 'Saved only: not connected.'],
        'whatsapp' => ['label' => 'WhatsApp Business', 'category' => IntegrationCategory::Messaging, 'default' => false, 'effect' => 'Off skips WhatsApp messages. No provider is connected yet.'],
        'smtp' => ['label' => 'SMTP email', 'category' => IntegrationCategory::Email, 'default' => true, 'effect' => 'Saved only: email keeps being sent.'],
    ];

    /**
     * The key an entered name stands for: a built-in's key when the name matches its key or label.
     */
    public static function keyFor(string $name): string
    {
        $slug = Str::slug($name, '_');

        foreach (self::ALL as $key => $integration) {
            if ($slug === $key || $slug === Str::slug($integration['label'], '_')) {
                return $key;
            }
        }

        return $slug;
    }

    public static function isBuiltIn(string $key): bool
    {
        return array_key_exists($key, self::ALL);
    }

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
