<?php

declare(strict_types=1);

namespace App\Actions\Settings;

use App\Actions\Admin\Settings\GetAdminSettings;
use App\Models\Setting;
use App\Support\BrandLogo;
use App\Support\Features;

/**
 * Returns all settings flagged as public as an associative key-value map.
 */
final class GetPublicSettings
{
    public function __construct(
        private readonly GetAdminSettings $getAdminSettings,
    ) {}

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

        // Academy identity and branding, with defaults for anything not saved yet.
        $managed = $this->getAdminSettings->handle();
        $result['profile'] = $managed['profile'];
        $result['branding'] = [
            'logo_url' => BrandLogo::url($managed['branding']['logo_media_id']),
            'primary_color' => $managed['branding']['primary_color'],
            'secondary_color' => $managed['branding']['secondary_color'],
        ];

        return $result;
    }
}
