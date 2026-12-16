<?php

declare(strict_types=1);

namespace App\Http\Resources\Applications;

use App\Actions\Scholarships\ComputeScholarshipCoverage;
use App\Enums\ApplicationType;
use App\Models\Application;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{application: Application, status_token: string} $resource
 */
class ApplicationCreatedResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Application $application */
        $application = $this->resource['application'];
        $statusToken = $this->resource['status_token'];

        $data = [
            'id' => $application->id,
            'reference' => $application->reference,
            'status_token' => $statusToken,
            'type' => $application->type->value,
            'status' => $application->status->value,
            'programme' => $application->programme !== null ? [
                'slug' => $application->programme->slug,
                'name' => $application->programme->name,
                'short_name' => $application->programme->short_name,
            ] : null,
            'cohort' => $application->cohort !== null ? [
                'id' => $application->cohort->id,
                'name' => $application->cohort->name,
            ] : null,
            'starting_point' => $application->starting_point->value,
            'environment' => $application->environment->value,
            'consent_at' => $application->consent_at->toIso8601String(),
            'consent_version' => $application->consent_version,
            'submitted_at' => $application->submitted_at?->toIso8601String(),
        ];

        if ($application->type === ApplicationType::Scholarship && $application->scholarship !== null) {
            $detail = $application->scholarshipDetail;
            $feeKobo = $application->cohort?->effectiveFeeKobo()
                ?? $application->loadMissing('programme')->programme?->price_override_kobo;
            $computed = app(ComputeScholarshipCoverage::class)->handle(
                $application->scholarship,
                $feeKobo,
            );

            $data['scholarship'] = [
                'code' => $application->scholarship->code,
                'name' => $application->scholarship->name,
                'percent' => $application->scholarship->percent,
                'course_fee_kobo' => $computed['course_fee']->kobo(),
                'course_fee' => $computed['course_fee']->format(),
                'coverage_kobo' => $computed['coverage']->kobo(),
                'coverage' => $computed['coverage']->format(),
                'balance_kobo' => $computed['balance']->kobo(),
                'balance' => $computed['balance']->format(),
                'currency' => $computed['course_fee']->currency(),
                'decision' => $detail?->decision->value,
                'decision_due_at' => $detail?->decision_due_at?->toIso8601String(),
            ];
        }

        return $data;
    }
}
