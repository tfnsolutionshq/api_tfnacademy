<?php

declare(strict_types=1);

namespace App\Actions\Scholarships;

use App\Models\Scholarship;
use App\Support\Money;

/**
 * Retrieves an active scholarship by its unique code and computes coverage against the course fee.
 */
final class ShowScholarship
{
    public function __construct(
        private readonly ListScholarships $listScholarships,
        private readonly ComputeScholarshipCoverage $computeCoverage,
    ) {}

    /**
     * @return array{scholarship: Scholarship, course_fee: Money, coverage: Money, balance: Money}
     */
    public function handle(string $code, ?string $programmeSlug = null): array
    {
        $scholarship = Scholarship::query()
            ->active()
            ->where('code', strtolower(trim($code)))
            ->firstOrFail();

        $courseFee = $this->listScholarships->resolveCourseFee($programmeSlug);
        $computed = $this->computeCoverage->handle(
            $scholarship,
            $courseFee->kobo(),
            $courseFee->currency(),
        );

        return [
            'scholarship' => $scholarship,
            'course_fee' => $computed['course_fee'],
            'coverage' => $computed['coverage'],
            'balance' => $computed['balance'],
        ];
    }
}
