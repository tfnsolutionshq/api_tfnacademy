<?php

declare(strict_types=1);

namespace App\Actions\Admin\Scholarships;

use App\Models\Application;
use App\Models\Scholarship;
use Carbon\CarbonImmutable;

/**
 * Server-side eligibility re-check at award time.
 * Returns null if eligible, or an error string if not.
 */
final class CheckScholarshipEligibility
{
    public function handle(Application $application, Scholarship $scholarship, ?int $testScore = null): ?string
    {
        $rule = $scholarship->eligibility_rule;

        if (! is_array($rule) || $rule === []) {
            return null;
        }

        $assessedAt = $application->submitted_at ?? CarbonImmutable::now('UTC');
        $ageAtSubmission = $application->dob !== null
            ? (int) $application->dob->diffInYears($assessedAt)
            : null;

        // age_range: ['min' => int, 'max' => int]
        if (isset($rule['age_range']) && is_array($rule['age_range'])) {
            if ($ageAtSubmission === null) {
                return 'Date of birth is required for this scholarship.';
            }

            $min = (int) ($rule['age_range']['min'] ?? 0);
            $max = (int) ($rule['age_range']['max'] ?? PHP_INT_MAX);

            if ($ageAtSubmission < $min || $ageAtSubmission > $max) {
                return sprintf('Applicant age (%d) is outside the required range (%d–%d).', $ageAtSubmission, $min, $max);
            }
        }

        // max_age_exclusive: int (e.g. 18 means under 18)
        if (isset($rule['max_age_exclusive'])) {
            if ($ageAtSubmission === null) {
                return 'Date of birth is required for this scholarship.';
            }

            $maxAge = (int) $rule['max_age_exclusive'];
            if ($ageAtSubmission >= $maxAge) {
                return sprintf('Applicant must be under %d years old.', $maxAge);
            }

            if (empty($application->guardian_name) || empty($application->guardian_phone)) {
                return 'Parent/guardian consent (name and phone) is required for applicants under 18.';
            }
        }

        // gender: 'Female'
        if (isset($rule['gender'])) {
            $required = strtolower((string) $rule['gender']);
            $actual = strtolower((string) $application->gender);

            if ($actual !== $required) {
                return sprintf('This scholarship is restricted to %s applicants.', $rule['gender']);
            }
        }

        // min_aptitude_score: int (e.g. 85 for Talent Discovery)
        if (isset($rule['min_aptitude_score'])) {
            $required = (int) $rule['min_aptitude_score'];

            if ($testScore === null) {
                return 'An aptitude test score is required for this scholarship.';
            }

            if ($testScore < $required) {
                return sprintf('Aptitude score (%d) does not meet the minimum required (%d).', $testScore, $required);
            }
        }

        return null;
    }
}
