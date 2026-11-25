<?php

declare(strict_types=1);

namespace App\Actions\Admin\Programmes;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\Programme;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Updates programme fields (details, tags, tools and website settings). On a published programme
 * the change is live immediately; the previously published content is preserved as a version first.
 */
final class UpdateProgramme
{
    public function __construct(
        private readonly AdminAudit $audit,
        private readonly SnapshotProgramme $snapshot,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, Programme $programme, array $data, string $action = 'programme.updated'): Programme
    {
        return DB::transaction(function () use ($actor, $programme, $data, $action): Programme {
            $programme = Programme::query()->whereKey($programme->getKey())->lockForUpdate()->firstOrFail();

            $programme->fill($data);
            $changed = array_keys($programme->getDirty());

            if ($changed === []) {
                return $programme;
            }

            if (in_array('slug', $changed, true) && $programme->published_at !== null) {
                throw ValidationException::withMessages([
                    'slug' => ['The URL slug of a programme that has been published cannot change.'],
                ]);
            }

            if ($programme->published_at !== null) {
                $this->snapshot->ensureCurrent($programme);
            }

            $programme->save();
            FlushPublicCatalogueCache::afterCommit();

            $this->audit->record(
                actor: $actor,
                action: $action,
                target: $programme,
                metadata: ['fields' => $changed],
                text: "Updated programme {$programme->name}",
            );

            return $programme;
        });
    }
}
