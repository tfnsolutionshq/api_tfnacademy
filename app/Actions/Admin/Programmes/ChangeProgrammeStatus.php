<?php

declare(strict_types=1);

namespace App\Actions\Admin\Programmes;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\ProgrammeStatus;
use App\Models\Programme;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ChangeProgrammeStatus
{
    public function __construct(
        private readonly AdminAudit $audit,
        private readonly SnapshotProgramme $snapshot,
    ) {}

    public function handle(User $actor, Programme $programme, ProgrammeStatus $status): Programme
    {
        return DB::transaction(function () use ($actor, $programme, $status): Programme {
            $programme = Programme::query()->whereKey($programme->getKey())->lockForUpdate()->firstOrFail();
            $from = $programme->status;

            if ($from === $status) {
                return $programme;
            }

            $programme->status = $status;
            $programme->save();

            if ($status === ProgrammeStatus::Published) {
                $this->snapshot->ensureCurrent($programme, (string) $actor->getKey());
            }

            FlushPublicCatalogueCache::afterCommit();

            $this->audit->record(
                actor: $actor,
                action: 'programme.status_changed',
                target: $programme,
                metadata: ['from' => $from->value, 'to' => $status->value],
                text: "Changed {$programme->name} to {$status->value}",
            );

            return $programme;
        });
    }
}
