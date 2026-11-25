<?php

declare(strict_types=1);

namespace App\Actions\Admin\Programmes;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\ProgrammeStatus;
use App\Models\Programme;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Publishes the current content as a new version. Running cohorts keep the version they started on.
 */
final class PublishProgrammeVersion
{
    public function __construct(
        private readonly AdminAudit $audit,
        private readonly SnapshotProgramme $snapshot,
    ) {}

    public function handle(User $actor, Programme $programme): Programme
    {
        return DB::transaction(function () use ($actor, $programme): Programme {
            $programme = Programme::query()->whereKey($programme->getKey())->lockForUpdate()->firstOrFail();

            // A programme that was never published keeps version 1 for its first publication.
            if ($programme->published_at !== null || $programme->versions()->exists()) {
                $this->snapshot->ensureCurrent($programme);
                $programme->version = max($programme->version, (int) $programme->versions()->max('version')) + 1;
            }

            $programme->status = ProgrammeStatus::Published;
            $programme->save();

            $this->snapshot->ensureCurrent($programme, (string) $actor->getKey());
            FlushPublicCatalogueCache::afterCommit();

            $this->audit->record(
                actor: $actor,
                action: 'programme.version_published',
                target: $programme,
                metadata: ['version' => $programme->version],
                text: "Published version {$programme->version} of {$programme->name}",
            );

            return $programme;
        });
    }
}
