<?php

declare(strict_types=1);

namespace App\Http\Resources\Scholarships;

use App\Models\Scholarship;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{
 *     scholarship: Scholarship,
 *     course_fee: Money,
 *     coverage: Money,
 *     balance: Money,
 * } $resource
 */
class ScholarshipResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Scholarship $scholarship */
        $scholarship = $this->resource['scholarship'];
        /** @var Money $courseFee */
        $courseFee = $this->resource['course_fee'];
        /** @var Money $coverage */
        $coverage = $this->resource['coverage'];
        /** @var Money $balance */
        $balance = $this->resource['balance'];

        return [
            'id' => $scholarship->id,
            'code' => $scholarship->code,
            'name' => $scholarship->name,
            'percent' => $scholarship->percent,
            'icon' => $scholarship->icon,
            'badge' => $scholarship->badge,
            'description' => $scholarship->description,
            'requirements' => $scholarship->requirements,
            'applicant_prompt' => $scholarship->applicant_prompt,
            'requires_financial_circumstances' => $scholarship->requires_financial_circumstances,
            'eligibility_rule' => $scholarship->eligibility_rule,
            'is_draft_addition' => $scholarship->is_draft_addition,
            'course_fee_kobo' => $courseFee->kobo(),
            'course_fee' => $courseFee->format(),
            'coverage_kobo' => $coverage->kobo(),
            'coverage' => $coverage->format(),
            'balance_kobo' => $balance->kobo(),
            'balance' => $balance->format(),
            'currency' => $courseFee->currency(),
        ];
    }
}
