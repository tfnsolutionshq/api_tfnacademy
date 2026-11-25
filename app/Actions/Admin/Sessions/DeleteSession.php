<?php

declare(strict_types=1);

namespace App\Actions\Admin\Sessions;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\ClassSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class DeleteSession
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    public function handle(User $actor, ClassSession $session): void
    {
        DB::transaction(function () use ($actor, $session): void {
            if ($session->attendances()->exists()) {
                throw new ConflictHttpException('Attendance has been recorded for this session, so it cannot be deleted.');
            }

            $session->delete();

            $this->audit->record(
                actor: $actor,
                action: 'session.deleted',
                target: $session,
                metadata: ['cohort_id' => $session->cohort_id],
                text: "Deleted session {$session->title}",
            );
        });
    }
}
