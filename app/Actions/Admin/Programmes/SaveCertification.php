<?php

declare(strict_types=1);

namespace App\Actions\Admin\Programmes;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\Certification;
use App\Models\Programme;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates or renames a certification. A rename shows on every programme using it, so their current versions are
 * snapshotted first and the public cache is flushed.
 */
final class SaveCertification
{
    public function __construct(
        private readonly AdminAudit $audit,
        private readonly SnapshotProgramme $snapshot,
    ) {}

    public function handle(User $actor, ?Certification $certification, string $name): Certification
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        return DB::transaction(function () use ($actor, $certification, $name): Certification {
            $duplicate = Certification::query()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->when($certification !== null, static fn ($query) => $query->whereKeyNot($certification?->getKey()))
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages(['name' => ['A certification with this name already exists.']]);
            }

            if ($certification === null) {
                $certification = Certification::query()->create(['name' => $name]);
                $this->record($actor, $certification, 'created', ['name' => $name]);

                return $certification;
            }

            if ($certification->name === $name) {
                return $certification;
            }

            $before = $certification->name;
            $programmes = Programme::withTrashed()
                ->whereHas('certifications', static fn ($query) => $query->whereKey($certification->getKey()))
                ->lockForUpdate()
                ->get();

            foreach ($programmes as $programme) {
                if ($programme->published_at !== null) {
                    $this->snapshot->ensureCurrent($programme);
                }
            }

            $certification->update(['name' => $name]);
            $programmes->each->touch();
            FlushPublicCatalogueCache::afterCommit();

            $this->record($actor, $certification, 'updated', ['before' => $before, 'after' => $name]);

            return $certification;
        });
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function record(User $actor, Certification $certification, string $verb, array $metadata): void
    {
        $this->audit->record(
            actor: $actor,
            action: "programme.certification_{$verb}",
            target: $certification,
            metadata: $metadata,
            text: ucfirst($verb)." certification {$certification->name}",
        );
    }
}
