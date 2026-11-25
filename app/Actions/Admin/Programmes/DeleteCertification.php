<?php

declare(strict_types=1);

namespace App\Actions\Admin\Programmes;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\Certification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Deletes an unused certification. One still on a programme is refused, so nothing vanishes from a live page.
 */
final class DeleteCertification
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    public function handle(User $actor, Certification $certification): void
    {
        DB::transaction(function () use ($actor, $certification): void {
            $certification = Certification::query()->whereKey($certification->getKey())->lockForUpdate()->firstOrFail();

            // Counts archived and deleted programmes too: the database would silently drop the link.
            $uses = DB::table('programme_certification')->where('certification_id', $certification->getKey())->count();

            if ($uses > 0) {
                throw new ConflictHttpException("This certification is used by {$uses} programme(s). Remove it from them first.");
            }

            $certification->delete();

            $this->audit->record(
                actor: $actor,
                action: 'programme.certification_deleted',
                target: $certification,
                metadata: ['name' => $certification->name],
                text: "Deleted certification {$certification->name}",
            );
        });
    }
}
