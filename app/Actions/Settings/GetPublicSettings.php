<?php

declare(strict_types=1);

namespace App\Actions\Settings;

use App\Models\Setting;
use App\Support\Features;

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

        // Lets the website hide what is switched off.
        $result['features'] = Features::all();

        return $result;
    }
}
