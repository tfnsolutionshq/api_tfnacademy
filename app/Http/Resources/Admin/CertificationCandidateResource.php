<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Actions\Admin\Certificates\CertificateEligibility;
use App\Models\Enrolment;
use Illuminate\Http\Request;

/**
 * A learner with the figures behind their certificate eligibility.
 *
 * @mixin Enrolment
 */
class CertificationCandidateResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'enrolment_id' => $this->id,
            'status' => $this->status->value,
            'name' => $this->application?->name,
            'email' => $this->application?->email,
            'reference' => $this->application?->reference,
            'programme' => ['id' => $this->programme_id, 'name' => $this->programme?->name],
            'cohort' => $this->cohort !== null ? ['id' => $this->cohort->id, 'name' => $this->cohort->name] : null,
            ...app(CertificateEligibility::class)->evaluate($this->resource),
        ];
    }
}
