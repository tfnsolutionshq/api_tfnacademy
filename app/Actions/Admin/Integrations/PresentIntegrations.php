<?php

declare(strict_types=1);

namespace App\Actions\Admin\Integrations;

use App\Models\Integration;
use App\Support\Integrations;

/**
 * The one shape integrations are returned in. A secret key is never included, only a hint that it is set.
 */
final class PresentIntegrations
{
    /** Shorter secrets would give away too much through their last characters. */
    private const HINT_MIN_LENGTH = 12;

    /**
     * Built-ins first, then added providers by name.
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        $saved = Integration::query()->orderBy('name')->get()->keyBy('key');
        $keys = array_unique([...array_keys(Integrations::ALL), ...$saved->keys()->all()]);

        return array_values(array_map(
            fn (string $key): array => $this->one($key, $saved->get($key)),
            $keys,
        ));
    }

    /**
     * @return array<string, mixed>
     */
    public function one(string $key, ?Integration $saved): array
    {
        $builtIn = Integrations::ALL[$key] ?? null;
        $secret = $saved?->secret_key;
        $name = $builtIn['label'] ?? (string) $saved?->name;

        return [
            'key' => $key,
            'name' => $name,
            'label' => $name,
            'category' => ($saved->category ?? $builtIn['category'] ?? null)?->value,
            'description' => $saved?->description,
            'enabled' => $builtIn !== null ? Integrations::enabled($key) : (bool) $saved?->is_enabled,
            // Built-ins report what the app really uses (`.env`), not what is saved here.
            'configured' => $builtIn !== null
                ? Integrations::configured($key)
                : $secret !== null || $saved?->public_key !== null,
            'effect' => $builtIn['effect'] ?? 'Saved only: not connected.',
            'built_in' => $builtIn !== null,
            'public_key' => $saved?->public_key,
            'has_secret_key' => $secret !== null,
            'secret_key_last4' => $secret !== null && strlen($secret) >= self::HINT_MIN_LENGTH ? substr($secret, -4) : null,
            'webhook_url' => $saved?->webhook_url,
        ];
    }
}
