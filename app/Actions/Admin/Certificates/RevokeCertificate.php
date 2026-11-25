<?php

declare(strict_types=1);

namespace App\Actions\Admin\Certificates;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\CertificateStatus;
use App\Models\Certificate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Revokes a certificate. Verification reads the row directly, so it takes effect at once.
 * The enrolment stays completed. Revoking twice changes nothing.
 */
final class RevokeCertificate
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    public function handle(User $actor, Certificate $certificate, string $reason): Certificate
    {
        return DB::transaction(function () use ($actor, $certificate, $reason): Certificate {
            $certificate = Certificate::query()->whereKey($certificate->id)->lockForUpdate()->firstOrFail();

            if ($certificate->status === CertificateStatus::Revoked) {
                return $certificate;
            }

            $certificate->forceFill([
                'status' => CertificateStatus::Revoked,
                'revoked_at' => CarbonImmutable::now('UTC'),
                'revoke_reason' => $reason,
                'revoked_by' => $actor->id,
                'active_enrolment_id' => null,
            ])->save();

            $this->audit->record(
                actor: $actor,
                action: 'certificate.revoked',
                target: $certificate,
                metadata: ['number' => $certificate->number, 'reason' => $reason],
                text: "Revoked {$certificate->number}",
            );

            return $certificate;
        });
    }
}
