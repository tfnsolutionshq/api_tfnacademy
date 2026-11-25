<?php

declare(strict_types=1);

namespace App\Actions\Admin\Settings;

use App\Models\Setting;
use App\Support\Settings\SettingsRegistry;

/**
 * Returns the registry-managed settings grouped as `{group: {name: value}}`, falling back to defaults.
 */
final class GetAdminSettings
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function handle(): array
    {
        $definitions = SettingsRegistry::definitions();

        $stored = Setting::query()
            ->whereIn('key', array_keys($definitions))
            ->get()
            ->keyBy('key');

        /** @var array<string, array<string, mixed>> $grouped */
        $grouped = array_fill_keys(SettingsRegistry::GROUPS, []);
        foreach ($definitions as $key => $definition) {
            [$group, $name] = explode('.', $key, 2);
            $row = $stored->get($key);

            $grouped[$group][$name] = $row instanceof Setting ? $row->typedValue() : $definition['default'];
        }

        return $grouped;
    }
}
