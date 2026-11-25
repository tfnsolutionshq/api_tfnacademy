<?php

declare(strict_types=1);

namespace App\Actions\Admin\Programmes;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\Application;
use App\Models\Programme;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class DeleteProgramme
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    public function handle(User $actor, Programme $programme): void
    {
        DB::transaction(function () use ($actor, $programme): void {
            $programme = Programme::query()->whereKey($programme->getKey())->lockForUpdate()->firstOrFail();

            if ($programme->cohorts()->exists() || Application::withTrashed()->where('programme_id', $programme->getKey())->exists()) {
                throw new ConflictHttpException('This programme has cohorts or applications. Archive it instead.');
            }

            $programme->delete();
            FlushPublicCatalogueCache::afterCommit();

            $this->audit->record(
                actor: $actor,
                action: 'programme.deleted',
                target: $programme,
                metadata: ['slug' => $programme->slug],
                text: "Deleted programme {$programme->name}",
            );
        });
    }
}
