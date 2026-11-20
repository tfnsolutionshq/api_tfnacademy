<?php

declare(strict_types=1);

namespace App\Actions\Settings;

use App\Models\Setting;

/**
 * Returns all settings flagged as public as an associative key-value map.
 */
final class GetPublicSettings
{
    /**
     * @return array<string, mixed>
     */
    public function handle(): array
    {
        $settings = Setting::query()
            ->public()
            ->orderBy('key')
            ->get();

        $result = [];
        foreach ($settings as $setting) {
            $result[$setting->key] = $setting->typedValue();
        }

        return $result;
    }
}
