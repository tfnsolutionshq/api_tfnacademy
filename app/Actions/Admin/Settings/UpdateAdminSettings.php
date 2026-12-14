<?php

declare(strict_types=1);

namespace App\Actions\Admin\Settings;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\SettingType;
use App\Models\Setting;
use App\Models\User;
use App\Support\BrandLogo;
use App\Support\Settings\SettingsRegistry;
use Illuminate\Support\Facades\DB;

/**
 * Upserts registry-managed settings through Eloquent (so cache observers fire) and audits before/after values.
 */
final class UpdateAdminSettings
{
    public function __construct(
        private readonly GetAdminSettings $getAdminSettings,
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $values  flat `group.name` => value
     * @return array<string, array<string, mixed>>
     */
    public function handle(User $actor, array $values): array
    {
        $definitions = SettingsRegistry::definitions();

        $previousLogo = $this->getAdminSettings->handle()['branding']['logo_media_id'];

        DB::transaction(function () use ($actor, $values, $definitions): void {
            $current = $this->flatten($this->getAdminSettings->handle());
            $changes = [];

            foreach ($values as $key => $value) {
                $definition = $definitions[$key];

                if ($current[$key] === $value) {
                    continue;
                }

                $setting = Setting::query()->firstOrNew(['key' => $key]);
                $setting->fill([
                    'value' => $this->toStorage($definition['type'], $value),
                    'type' => $definition['type'],
                    'is_public' => false,
                    'description' => $definition['description'],
                ])->save();

                $changes[$key] = ['from' => $current[$key], 'to' => $value];
            }

            if ($changes !== []) {
                $this->audit->record(
                    actor: $actor,
                    action: 'settings.updated',
                    metadata: ['changes' => $changes],
                    text: 'Updated settings: '.implode(', ', array_keys($changes)),
                );
            }
        });

        // Run even when the id is unchanged, so saving it again restores a missing public copy.
        if (array_key_exists('branding.logo_media_id', $values)) {
            BrandLogo::publish($values['branding.logo_media_id'], $previousLogo);
        }

        return $this->getAdminSettings->handle();
    }

    /**
     * @param  array<string, array<string, mixed>>  $grouped
     * @return array<string, mixed>
     */
    private function flatten(array $grouped): array
    {
        $flat = [];

        foreach ($grouped as $group => $items) {
            foreach ($items as $name => $value) {
                $flat["{$group}.{$name}"] = $value;
            }
        }

        return $flat;
    }

    private function toStorage(SettingType $type, mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return match ($type) {
            SettingType::Boolean => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false',
            SettingType::Integer => (string) (int) $value,
            SettingType::Json => (string) json_encode($value),
            SettingType::String => (string) $value,
        };
    }
}
