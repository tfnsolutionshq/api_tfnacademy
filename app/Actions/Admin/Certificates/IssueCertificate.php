<?php

declare(strict_types=1);

namespace App\Actions\Admin\Certificates;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\EnrolmentStatus;
use App\Models\Certificate;
use App\Models\Enrolment;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Issues a certificate to a ready learner and marks the enrolment completed.
 */
final class IssueCertificate
{
    public function __construct(
        private readonly CertificateEligibility $eligibility,
        private readonly CertificateLevel $level,
        private readonly CreateCertificate $create,
        private readonly AdminAudit $audit,
    ) {}

    public function handle(User $actor, string $enrolmentId, ?string $level = null): Certificate
    {
        try {
            return DB::transaction(function () use ($actor, $enrolmentId, $level): Certificate {
                // First statement: a second request for this learner waits here, then sees the certificate.
                $enrolment = Enrolment::query()->whereKey($enrolmentId)->lockForUpdate()->firstOrFail();

                $existing = Certificate::withTrashed()->where('enrolment_id', $enrolment->id)->latest('issued_at')->first();

                if ($existing !== null) {
                    throw new ConflictHttpException("This learner already has certificate {$existing->number}. Use reissue to replace it.");
                }

                if (! $this->eligibility->evaluate($enrolment)['ready']) {
                    throw new ConflictHttpException('This learner is not ready to certify.');
                }

                $enrolment->loadMissing(['application', 'programme']);
                $application = $enrolment->application;

                if ($application === null) {
                    throw new ConflictHttpException('This enrolment has no application to take the name from.');
                }

                $certificate = $this->create->handle([
                    'holder_name' => $application->name,
                    'programme_id' => $enrolment->programme_id,
                    'level' => $this->level->handle($enrolment->programme_id, $level, $application),
                    'enrolment_id' => $enrolment->id,
                    'issued_by' => $actor->id,
                ]);

                $enrolment->update(['status' => EnrolmentStatus::Completed]);

                $this->audit->record(
                    actor: $actor,
                    action: 'certificate.issued',
                    target: $certificate,
                    metadata: ['number' => $certificate->number, 'enrolment_id' => $enrolment->id],
                    text: "Issued {$certificate->number} to {$certificate->holder_name}",
                );

                return $certificate;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException('A certificate was issued for this learner at the same moment. Refresh and check.');
        }
    }
}
