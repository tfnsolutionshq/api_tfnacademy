<?php

declare(strict_types=1);

namespace App\Actions\Admin\Certificates;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\Certificate;
use App\Models\Enrolment;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Replaces a certificate with a new number: the old one is revoked and linked. A certificate is replaced once;
 * reissue the replacement to correct it again.
 */
final class ReissueCertificate
{
    public function __construct(
        private readonly RevokeCertificate $revoke,
        private readonly CreateCertificate $create,
        private readonly CertificateLevel $level,
        private readonly AdminAudit $audit,
    ) {}

    public function handle(User $actor, Certificate $certificate, string $reason, ?string $holderName = null, ?string $level = null): Certificate
    {
        try {
            return DB::transaction(function () use ($actor, $certificate, $reason, $holderName, $level): Certificate {
                // Same lock order as issuing: enrolment, then certificate, then counter.
                if ($certificate->enrolment_id !== null) {
                    Enrolment::query()->whereKey($certificate->enrolment_id)->lockForUpdate()->first();
                }

                $old = Certificate::query()->whereKey($certificate->id)->lockForUpdate()->firstOrFail();

                if (Certificate::withTrashed()->where('reissued_from_id', $old->id)->exists()) {
                    throw new ConflictHttpException('This certificate has already been reissued.');
                }

                if ($old->enrolment_id !== null
                    && Certificate::query()->where('active_enrolment_id', $old->enrolment_id)->whereKeyNot($old->id)->exists()) {
                    throw new ConflictHttpException('This learner already has another valid certificate.');
                }

                $newLevel = $level !== null ? $this->level->handle($old->programme_id, $level) : $old->level;

                $this->revoke->handle($actor, $old, $reason);

                $new = $this->create->handle([
                    'holder_name' => $holderName ?? $old->holder_name,
                    'programme_id' => $old->programme_id,
                    'level' => $newLevel,
                    'enrolment_id' => $old->enrolment_id,
                    'issued_by' => $actor->id,
                    'reissued_from_id' => $old->id,
                ]);

                $this->audit->record(
                    actor: $actor,
                    action: 'certificate.reissued',
                    target: $new,
                    metadata: ['from' => $old->number, 'to' => $new->number, 'reason' => $reason],
                    text: "Reissued {$old->number} as {$new->number}",
                );

                return $new;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException('This certificate was changed at the same moment. Refresh and check.');
        }
    }
}
