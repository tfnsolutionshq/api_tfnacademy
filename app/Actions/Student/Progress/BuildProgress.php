<?php

declare(strict_types=1);

namespace App\Actions\Student\Progress;

use App\Actions\Admin\Certificates\CertificateEligibility;
use App\Actions\Student\Learn\CalculateCompletion;
use App\Actions\Student\Streak\StreakStatus;
use App\Enums\CertificateStatus;
use App\Models\Certificate;
use App\Models\Enrolment;
use App\Models\PointAward;
use App\Models\StudentStreak;

/**
 * "How am I doing?" for one cohort: completion, attendance, grade, points, streak, badges and the certificate criteria.
 *
 * The certificate criteria are the admin side's own: thresholds from {@see CertificateEligibility::thresholds()} (the
 * admin-editable `certificates.*` settings) and figures from {@see CertificateEligibility::evaluate()}, judged by
 * {@see CertificateEligibility::criteria()}. Nothing is copied here, so a rule change in admin changes what the learner
 * sees at once. The completion, grade and capstone figures are the ones staff recorded, exactly what admin uses; the live
 * course progress is shown separately as `completion_percent`.
 */
final class BuildProgress
{
    public function __construct(
        private readonly CalculateCompletion $completion,
        private readonly CertificateEligibility $eligibility,
        private readonly StreakStatus $streaks,
        private readonly BuildBadges $badges,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Enrolment $enrolment): array
    {
        $progress = $this->completion->handle($enrolment);
        $figures = $this->eligibility->evaluate($enrolment);
        $rules = $this->eligibility->thresholds();
        $met = CertificateEligibility::criteria(
            $figures['completion_percent'],
            $figures['average_grade'],
            $figures['sessions_recorded'],
            $figures['sessions_attended'],
            $figures['capstone_approved'],
            $rules,
        );
        $streak = StudentStreak::query()->where('user_id', $enrolment->user_id)->first();

        return [
            'enrolment' => ['id' => $enrolment->id, 'status' => $enrolment->status->value],
            'cohort' => $enrolment->cohort === null ? null : ['id' => $enrolment->cohort->id, 'name' => $enrolment->cohort->name],
            'programme' => $enrolment->programme === null ? null : ['id' => $enrolment->programme->id, 'name' => $enrolment->programme->name],
            'completion_percent' => $progress['percent'],
            'progress' => ['completed' => $progress['completed'], 'total' => $progress['total']],
            'attendance' => [
                'percent' => $figures['attendance_percent'],
                'sessions_recorded' => $figures['sessions_recorded'],
                'sessions_attended' => $figures['sessions_attended'],
            ],
            'average_grade' => $figures['average_grade'],
            'points' => ['total' => (int) PointAward::query()->where('enrolment_id', $enrolment->id)->sum('points')],
            'streak' => $this->streaks->handle($streak),
            'badges' => $this->badges->handle($enrolment, $streak, $progress['percent']),
            'certificate' => [
                'ready' => $figures['ready'],
                'rules_met' => $figures['rules_met'],
                'criteria' => [
                    ['key' => 'completion', 'label' => 'Course completion (%)', 'required' => $rules['min_completion'], 'value' => $figures['completion_percent'], 'met' => $met['completion']],
                    ['key' => 'attendance', 'label' => 'Class attendance (%)', 'required' => $rules['min_attendance'], 'value' => $figures['attendance_percent'], 'met' => $met['attendance']],
                    ['key' => 'grade', 'label' => 'Pass mark: average grade (%)', 'required' => $rules['min_grade'], 'value' => $figures['average_grade'], 'met' => $met['grade']],
                    ['key' => 'capstone', 'label' => 'Capstone project approved', 'required' => $rules['require_capstone'], 'value' => $figures['capstone_approved'], 'met' => $met['capstone']],
                ],
                'issued' => $this->issued($enrolment),
            ],
        ];
    }

    /**
     * @return array{number: string, issued_at: string}|null
     */
    private function issued(Enrolment $enrolment): ?array
    {
        $certificate = Certificate::query()
            ->where('enrolment_id', $enrolment->id)
            ->where('status', CertificateStatus::Valid->value)
            ->latest('issued_at')
            ->first(['number', 'issued_at']);

        return $certificate === null ? null : ['number' => $certificate->number, 'issued_at' => $certificate->issued_at->utc()->toIso8601String()];
    }
}
