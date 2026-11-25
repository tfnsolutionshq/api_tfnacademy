<?php

declare(strict_types=1);

namespace App\Actions\Admin\Programmes;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\Certification;
use App\Models\Programme;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SyncCertifications
{
    public function __construct(
        private readonly AdminAudit $audit,
        private readonly SnapshotProgramme $snapshot,
    ) {}

    /**
     * @param  list<string>  $names  in display order
     */
    public function handle(User $actor, Programme $programme, array $names): Programme
    {
        return DB::transaction(function () use ($actor, $programme, $names): Programme {
            $programme = Programme::query()->whereKey($programme->getKey())->lockForUpdate()->firstOrFail();
            $before = $programme->certifications()->pluck('name')->all();

            if ($before === $names) {
                return $programme;
            }

            if ($programme->published_at !== null) {
                $this->snapshot->ensureCurrent($programme);
            }

            $sync = [];

            foreach ($names as $index => $name) {
                $certification = Certification::query()->firstOrCreate(['name' => $name]);
                $sync[(string) $certification->getKey()] = ['sort_order' => $index + 1];
            }

            $programme->certifications()->sync($sync);
            // Pivot changes fire no model events, so touch to invalidate the public cache.
            $programme->touch();
            FlushPublicCatalogueCache::afterCommit();

            $this->audit->record(
                actor: $actor,
                action: 'programme.certifications_updated',
                target: $programme,
                metadata: ['before' => $before, 'after' => $names],
                text: "Updated certifications of {$programme->name}",
            );

            return $programme;
        });
    }
}
