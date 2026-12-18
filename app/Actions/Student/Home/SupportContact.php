<?php

declare(strict_types=1);

namespace App\Actions\Student\Home;

use App\Models\Setting;
use App\Support\Settings\SettingsRegistry;

/**
 * The support contact shown to waiting students: the `support.*` settings, which fall back to the configured mailbox
 * and WhatsApp number until staff change them.
 */
final class SupportContact
{
    private const KEYS = ['support.email', 'support.phone', 'support.whatsapp'];

    /**
     * @return array{email: string|null, phone: string|null, whatsapp: string|null}
     */
    public function handle(): array
    {
        $definitions = SettingsRegistry::definitions();
        $stored = Setting::query()->whereIn('key', self::KEYS)->get()->keyBy('key');

        $value = static function (string $key) use ($definitions, $stored): ?string {
            $row = $stored->get($key);
            $raw = $row instanceof Setting ? $row->typedValue() : $definitions[$key]['default'];

            return is_string($raw) && $raw !== '' ? $raw : null;
        };

        return [
            'email' => $value('support.email'),
            'phone' => $value('support.phone'),
            'whatsapp' => $value('support.whatsapp'),
        ];
    }
}
