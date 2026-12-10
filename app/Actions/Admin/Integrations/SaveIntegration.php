<?php

declare(strict_types=1);

namespace App\Actions\Admin\Integrations;

use App\Actions\Admin\Audit\AdminAudit;
use App\Actions\Admin\Settings\UpdateAdminSettings;
use App\Models\Integration;
use App\Models\User;
use App\Support\Integrations;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Adds, edits and removes integration details. Audit entries name the changed fields, never their values.
 */
final class SaveIntegration
{
    public function __construct(
        private readonly AdminAudit $audit,
        private readonly UpdateAdminSettings $updateSettings,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: Integration}
     */
    public function create(User $actor, array $data): array
    {
        $key = Integrations::keyFor((string) $data['name']);

        if ($key === '') {
            throw ValidationException::withMessages(['name' => ['The name needs at least one letter or number.']]);
        }

        if (Integration::query()->where('key', $key)->exists()) {
            throw $this->taken();
        }

        try {
            return [$key, $this->store($actor, $key, new Integration(['key' => $key]), $data, 'added')];
        } catch (UniqueConstraintViolationException) {
            throw $this->taken();
        }
    }

    /**
     * A built-in can be edited before anything has been saved for it.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, string $key, array $data): Integration
    {
        $integration = Integration::query()->where('key', $key)->first();

        if ($integration === null) {
            if (! Integrations::isBuiltIn($key)) {
                throw new NotFoundHttpException('Integration not found.');
            }

            $integration = new Integration(['key' => $key, 'category' => Integrations::ALL[$key]['category']]);
        }

        if (! Integrations::isBuiltIn($key) && isset($data['name'])) {
            $newKey = Integrations::keyFor((string) $data['name']);
            $clash = Integrations::isBuiltIn($newKey) || Integration::query()
                ->where('key', '!=', $key)
                ->where(fn ($query) => $query->where('key', $newKey)->orWhere('name', $data['name']))
                ->exists();

            if ($clash) {
                throw $this->taken();
            }
        }

        return $this->store($actor, $key, $integration, $data, 'updated');
    }

    public function delete(User $actor, string $key): void
    {
        if (Integrations::isBuiltIn($key)) {
            throw new ConflictHttpException('Built-in integrations cannot be removed. Disable it or clear its keys instead.');
        }

        DB::transaction(function () use ($actor, $key): void {
            $integration = Integration::query()->where('key', $key)->lockForUpdate()->first()
                ?? throw new NotFoundHttpException('Integration not found.');

            $integration->delete();
            $this->record($actor, $integration, 'removed');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function store(User $actor, string $key, Integration $integration, array $data, string $verb): Integration
    {
        $builtIn = Integrations::isBuiltIn($key);
        $enabled = array_key_exists('enabled', $data) ? (bool) $data['enabled'] : null;
        $switching = $builtIn && $enabled !== null && $enabled !== Integrations::enabled($key);

        // A built-in's switch changes how the live app behaves, so it keeps the settings permission.
        if ($switching && $actor->cannot('settings.update')) {
            throw new AuthorizationException('Switching a built-in integration on or off needs the settings.update permission.');
        }

        unset($data['enabled']);

        if ($builtIn) {
            $data['name'] = Integrations::ALL[$key]['label'];
        } elseif ($enabled !== null) {
            $data['is_enabled'] = $enabled;
        }

        return DB::transaction(function () use ($actor, $key, $integration, $data, $verb, $enabled, $switching): Integration {
            $integration->fill($data);
            $changed = array_keys($integration->getDirty());
            $integration->save();

            if ($switching) {
                $this->updateSettings->handle($actor, ["integrations.{$key}" => $enabled]);
            }

            if ($changed !== []) {
                $this->record($actor, $integration, $verb, $changed);
            }

            return $integration;
        });
    }

    private function taken(): ValidationException
    {
        return ValidationException::withMessages(['name' => ['This integration already exists. Edit it instead.']]);
    }

    /**
     * @param  list<string>  $fields
     */
    private function record(User $actor, Integration $integration, string $verb, array $fields = []): void
    {
        $this->audit->record(
            actor: $actor,
            action: "settings.integration_{$verb}",
            target: $integration,
            metadata: ['key' => $integration->key, 'fields' => $fields],
            text: ucfirst($verb)." integration \"{$integration->name}\"",
        );
    }
}
