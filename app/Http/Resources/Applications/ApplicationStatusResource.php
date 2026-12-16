<?php

declare(strict_types=1);

namespace App\Http\Resources\Applications;

use App\Actions\Scholarships\ComputeScholarshipCoverage;
use App\Enums\ApplicationType;
use App\Models\Application;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public-safe status projection for an application. Never exposes sensitive PII or encrypted fields.
 *
 * @mixin Application
 */
class ApplicationStatusResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = [
            'reference' => $this->reference,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'programme' => $this->programme !== null ? [
                'slug' => $this->programme->slug,
                'name' => $this->programme->name,
                'short_name' => $this->programme->short_name,
            ] : null,
            'cohort' => $this->cohort !== null ? [
                'id' => $this->cohort->id,
                'name' => $this->cohort->name,
            ] : null,
            'starting_point' => $this->starting_point->value,
            'environment' => $this->environment->value,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
        ];

        if ($this->type === ApplicationType::Scholarship && $this->scholarship !== null) {
            $detail = $this->scholarshipDetail;
            $feeKobo = $this->cohort?->effectiveFeeKobo()
                ?? $this->resource->loadMissing('programme')->programme?->price_override_kobo;
            $computed = app(ComputeScholarshipCoverage::class)->handle(
                $this->scholarship,
                $feeKobo,
            );

            $data['scholarship'] = [
                'code' => $this->scholarship->code,
                'name' => $this->scholarship->name,
                'percent' => $this->scholarship->percent,
                'course_fee_kobo' => $computed['course_fee']->kobo(),
                'course_fee' => $computed['course_fee']->format(),
                'coverage_kobo' => $computed['coverage']->kobo(),
                'coverage' => $computed['coverage']->format(),
                'balance_kobo' => $computed['balance']->kobo(),
                'balance' => $computed['balance']->format(),
                'currency' => $computed['course_fee']->currency(),
                'decision' => $detail?->decision->value,
                'decision_due_at' => $detail?->decision_due_at?->toIso8601String(),
                'decided_at' => $detail?->decided_at?->toIso8601String(),
            ];
        }

        return $data;
    }
}
