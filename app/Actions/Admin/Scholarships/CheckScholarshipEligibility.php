<?php

declare(strict_types=1);

namespace App\Actions\Admin\Scholarships;

use App\Models\Application;
use App\Models\Scholarship;
use Carbon\CarbonImmutable;

/**
 * Server-side eligibility re-check at award time.
 * Returns null if eligible, or an error string if not.
 *
 * `eligibility_rule` uses the stored `{"type": ...}` shape, the same one the public application form reads.
 * Score minimums live in `tfn.scholarship_min_scores`, keyed by scholarship code.
 */
final class CheckScholarshipEligibility
{
    public function handle(Application $application, Scholarship $scholarship, ?int $testScore = null): ?string
    {
        return $this->checkRule($application, $scholarship->eligibility_rule)
            ?? $this->checkMinimumScore($scholarship, $testScore);
    }

    /**
     * @param  array<string, mixed>|null  $rule
     */
    private function checkRule(Application $application, ?array $rule): ?string
    {
        if ($rule === null || $rule === []) {
            return null;
        }

        return match ($rule['type'] ?? null) {
            'age_range' => $this->checkAgeRange($application, (int) ($rule['min'] ?? 0), (int) ($rule['max'] ?? 100)),
            'max_age_exclusive' => $this->checkUnderAge($application, (int) ($rule['value'] ?? 18), (bool) ($rule['guardian_consent_required'] ?? false)),
            'gender' => $this->checkGender($application, (string) ($rule['equals'] ?? '')),
            // Never award past a rule this code cannot read.
            default => 'This scholarship has an eligibility rule that cannot be checked.',
        };
    }

    private function checkAgeRange(Application $application, int $min, int $max): ?string
    {
        $age = $this->ageAtSubmission($application);

        if ($age === null) {
            return 'Date of birth is required for this scholarship.';
        }

        return $age < $min || $age > $max
            ? sprintf('Applicant age (%d) is outside the required range (%d–%d).', $age, $min, $max)
            : null;
    }

    private function checkUnderAge(Application $application, int $limit, bool $guardianRequired): ?string
    {
        $age = $this->ageAtSubmission($application);

        if ($age === null) {
            return 'Date of birth is required for this scholarship.';
        }

        if ($age >= $limit) {
            return sprintf('Applicant must be under %d years old.', $limit);
        }

        if ($guardianRequired && (empty($application->guardian_name) || empty($application->guardian_phone))) {
            return 'Parent/guardian consent (name and phone) is required for applicants under 18.';
        }

        return null;
    }

    private function checkGender(Application $application, string $required): ?string
    {
        return strcasecmp((string) $application->gender, $required) !== 0
            ? sprintf('This scholarship is restricted to %s applicants.', $required)
            : null;
    }

    private function checkMinimumScore(Scholarship $scholarship, ?int $testScore): ?string
    {
        $minimum = config('tfn.scholarship_min_scores.'.$scholarship->code);

        if ($minimum === null) {
            return null;
        }

        if ($testScore === null) {
            return 'An aptitude test score is required for this scholarship.';
        }

        return $testScore < (int) $minimum
            ? sprintf('Aptitude score (%d) does not meet the minimum required (%d).', $testScore, $minimum)
            : null;
    }

    private function ageAtSubmission(Application $application): ?int
    {
        $assessedAt = $application->submitted_at ?? CarbonImmutable::now('UTC');

        return $application->dob !== null ? (int) $application->dob->diffInYears($assessedAt) : null;
    }
}
