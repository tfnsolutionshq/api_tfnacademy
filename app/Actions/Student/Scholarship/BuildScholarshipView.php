<?php

declare(strict_types=1);

namespace App\Actions\Student\Scholarship;

use App\Actions\Payments\CalculateFee;
use App\Enums\ApplicationStatus;
use App\Enums\QuizAttemptStatus;
use App\Enums\ScholarshipDecision;
use App\Models\Application;
use App\Models\AptitudeAttempt;
use App\Models\PromoCode;
use App\Support\Money;
use App\Support\Scholarships\AptitudeTestConfig;
use App\Support\Scholarships\ScholarshipApplicantStatus;

/**
 * What an applicant may know about their own scholarship application: status, scheme, what the test needs and what they
 * have done in it, and, only once awarded, the coverage, the amount still due and the issued code.
 *
 * Never: financial circumstances, the supporting document, motivation text, the decision note, who decided, or any
 * test question or answer. A full award has no code (it is covered by a zero-amount payment), so `code` is null then.
 */
final class BuildScholarshipView
{
    public function __construct(
        private readonly CalculateFee $fee,
        private readonly AptitudeTestConfig $config,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Application $application): array
    {
        $application->loadMissing(['programme', 'scholarship', 'scholarshipDetail', 'cohort']);
        $detail = $application->scholarshipDetail;
        $scholarship = $application->scholarship;
        $status = ScholarshipApplicantStatus::for($application);
        $awarded = $status === ScholarshipApplicantStatus::Awarded;

        $fee = $this->fee->handle($application);
        $currency = $fee['currency'];

        return [
            'reference' => $application->reference,
            'status' => $status->value,
            'submitted_at' => $application->submitted_at?->toIso8601String(),
            'programme' => $application->programme === null ? null : ['id' => $application->programme->id, 'name' => $application->programme->name],
            'scholarship' => $scholarship === null ? null : [
                'name' => $scholarship->name,
                'code' => $scholarship->code,
                'percent' => $scholarship->percent,
            ],
            'awarded' => $awarded,
            'coverage_percent' => $awarded ? $detail?->awarded_percent : null,
            'coverage_kobo' => $awarded ? $fee['scholarship_coverage']->kobo() : null,
            'coverage' => $awarded ? $fee['scholarship_coverage']->format() : null,
            'base_fee_kobo' => $fee['base_fee']->kobo(),
            'base_fee' => $fee['base_fee']->format(),
            // The fee after the scholarship only (a saved campaign code is not counted): what the payment will ask for.
            'amount_due_kobo' => $awarded ? $fee['fee']->kobo() : null,
            'amount_due' => $awarded ? Money::fromKobo($fee['fee']->kobo(), $currency)->format() : null,
            'currency' => $currency,
            'code' => $awarded ? $this->code($application) : null,
            'decided_at' => $awarded || $status === ScholarshipApplicantStatus::Declined ? $detail?->decided_at?->toIso8601String() : null,
            'test' => $this->test($application),
        ];
    }

    private function code(Application $application): ?string
    {
        $code = PromoCode::query()
            ->where('kind', PromoCode::KIND_SCHOLARSHIP)
            ->where('application_id', $application->id)
            ->latest()
            ->value('code');

        return is_string($code) ? $code : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function test(Application $application): array
    {
        $detail = $application->scholarshipDetail;
        $attempts = AptitudeAttempt::query()->where('application_id', $application->id)->orderBy('number')->get(['id', 'number', 'status', 'expires_at']);
        $open = $attempts->first(static fn (AptitudeAttempt $attempt): bool => $attempt->status === QuizAttemptStatus::InProgress && $attempt->expires_at->isFuture());
        $allowed = $this->config->attempts();
        $left = max(0, $allowed - $attempts->count());
        $awaiting = $application->status === ApplicationStatus::AssessmentPending && $detail?->decision === ScholarshipDecision::Pending;
        $ready = $awaiting && $this->config->problems() === [];

        return [
            // Staff have sent the test and it can be taken now (or carried on).
            'available' => $ready,
            'can_start' => $ready && $open === null && $left > 0,
            'minutes' => $this->config->minutes(),
            'pass_mark' => $this->config->passMark(),
            'question_count' => $ready ? $this->config->questions()->count() : null,
            'attempts_allowed' => $allowed,
            'attempts_used' => $attempts->count(),
            'attempts_left' => $left,
            'in_progress_attempt' => $open?->id,
            'sent_at' => $detail?->test_link_sent_at?->toIso8601String(),
            'result' => $detail?->test_score === null ? null : [
                'score' => $detail->test_score,
                'pass_mark' => $detail->test_pass_mark,
                'passed' => $detail->test_pass_mark !== null && $detail->test_score >= $detail->test_pass_mark,
                'recorded_at' => $detail->test_recorded_at?->toIso8601String(),
            ],
        ];
    }
}
