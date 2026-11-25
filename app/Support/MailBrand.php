<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Setting;
use Throwable;

/**
 * What the shared email layout (resources/views/vendor/mail) shows. Admin settings win over config.
 * Never throws: a settings problem must not stop an email.
 */
final class MailBrand
{
    private const SETTINGS = [
        'name' => 'profile.name',
        'color' => 'branding.primary_color',
        'email' => 'contact_email',
        'phone' => 'contact_phone',
        'address' => 'hub_address',
    ];

    /**
     * @return array{name: string, color: string, logo_url: string|null, url: string, email: string|null, phone: string|null, address: string|null}
     */
    public static function resolve(): array
    {
        try {
            $settings = Setting::query()->whereIn('key', array_values(self::SETTINGS))->pluck('value', 'key')->all();
        } catch (Throwable $e) {
            report($e);
            $settings = [];
        }

        $value = static function (string $field) use ($settings): ?string {
            $stored = trim((string) ($settings[self::SETTINGS[$field]] ?? ''));

            return $stored !== '' ? $stored : null;
        };

        $color = $value('color');
        $logo = trim((string) config('mail.brand.logo_url'));

        return [
            'name' => $value('name') ?? (string) config('mail.brand.name'),
            // Written into a style attribute, so only a plain hex colour is accepted.
            'color' => $color !== null && preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1
                ? $color
                : (string) config('mail.brand.color'),
            'logo_url' => $logo !== '' ? $logo : null,
            'url' => (string) config('app.frontend_url'),
            'email' => $value('email'),
            'phone' => $value('phone'),
            'address' => $value('address'),
        ];
    }
}
