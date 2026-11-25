<?php

declare(strict_types=1);

namespace App\Actions\Admin\Certificates;

use App\Enums\CertificateStatus;
use App\Jobs\Admin\GenerateCertificatePdf;
use App\Models\Certificate;
use App\Models\Enrolment;
use App\Notifications\CertificateIssuedNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The shared part of issue and reissue: numbers and stores the certificate, then (after commit)
 * queues its PDF and emails the learner. Call inside a transaction.
 */
final class CreateCertificate
{
    public function __construct(
        private readonly NextCertificateNumber $numbers,
    ) {}

    /**
     * @param  array{holder_name: string, programme_id: string, level: string, enrolment_id: string|null, issued_by: string, reissued_from_id?: string}  $attributes
     */
    public function handle(array $attributes): Certificate
    {
        $certificate = new Certificate;
        $certificate->forceFill([
            ...$attributes,
            'number' => $this->numbers->handle(),
            'active_enrolment_id' => $attributes['enrolment_id'],
            'status' => CertificateStatus::Valid,
            'issued_at' => CarbonImmutable::now('UTC'),
        ])->save();

        DB::afterCommit(static function () use ($certificate): void {
            GenerateCertificatePdf::dispatch($certificate->id);

            $application = $certificate->enrolment_id !== null
                ? Enrolment::query()->with('application')->find($certificate->enrolment_id)?->application
                : null;

            $application?->notify(new CertificateIssuedNotification($certificate->loadMissing('programme')));
        });

        return $certificate;
    }
}
