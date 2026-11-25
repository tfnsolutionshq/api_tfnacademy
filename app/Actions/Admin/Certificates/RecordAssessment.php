<?php

declare(strict_types=1);

namespace App\Actions\Admin\Certificates;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\Enrolment;
use App\Models\EnrolmentAssessment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class RecordAssessment
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $values  only the fields being changed
     */
    public function handle(User $actor, Enrolment $enrolment, array $values): void
    {
        DB::transaction(function () use ($actor, $enrolment, $values): void {
            $enrolment = Enrolment::query()->whereKey($enrolment->id)->lockForUpdate()->firstOrFail();

            if (! in_array($enrolment->status, CertificateEligibility::STATUSES, true)) {
                throw new ConflictHttpException('Only active or completed learners can be assessed.');
            }

            $assessment = EnrolmentAssessment::query()->firstOrNew(['enrolment_id' => $enrolment->id]);
            $assessment->fill($values);

            if ($assessment->exists && ! $assessment->isDirty()) {
                return;
            }

            $changes = $assessment->getDirty();
            $assessment->fill(['recorded_by' => $actor->id])->save();

            $this->audit->record(
                actor: $actor,
                action: 'certificate.assessment_recorded',
                target: $enrolment,
                metadata: ['changes' => $changes],
                text: 'Recorded a certification assessment',
            );
        });
    }
}
