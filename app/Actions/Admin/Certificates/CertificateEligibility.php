<?php

declare(strict_types=1);

namespace App\Actions\Admin\Certificates;

use App\Actions\Admin\Settings\GetAdminSettings;
use App\Enums\EnrolmentStatus;
use App\Models\Certificate;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\EnrolmentAssessment;
use App\Models\SessionAttendance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Eligibility (admin spec section 8): "ready" = every rule met OR facilitator-recommended.
 * {@see evaluate()} and {@see scopeReady()} apply the same maths; tests keep them in step.
 *
 * Attendance = sessions marked present / sessions of the current cohort where attendance was taken.
 */
final class CertificateEligibility
{
    public const STATUSES = [EnrolmentStatus::Active, EnrolmentStatus::Completed];

    public function __construct(
        private readonly GetAdminSettings $settings,
    ) {}

    /**
     * @return array{min_completion: int, min_attendance: int, min_grade: int, require_capstone: bool}
     */
    public function thresholds(): array
    {
        $rules = $this->settings->handle()['certificates'] ?? [];

        return [
            'min_completion' => (int) ($rules['min_completion'] ?? 90),
            'min_attendance' => (int) ($rules['min_attendance'] ?? 80),
            'min_grade' => (int) ($rules['min_grade'] ?? 60),
            'require_capstone' => (bool) ($rules['require_capstone'] ?? true),
        ];
    }

    /**
     * @return array{
     *     completion_percent: int|null, attendance_percent: float|null, average_grade: int|null,
     *     capstone_approved: bool, facilitator_recommended: bool,
     *     sessions_recorded: int, sessions_attended: int,
     *     rules_met: bool, ready: bool
     * }
     */
    public function evaluate(Enrolment $enrolment): array
    {
        return $this->evaluateMany(collect([$enrolment]))[$enrolment->id];
    }

    /**
     * The figures for several learners with a fixed number of queries.
     *
     * @param  Collection<int, Enrolment>  $enrolments
     * @return array<string, array{
     *     completion_percent: int|null, attendance_percent: float|null, average_grade: int|null,
     *     capstone_approved: bool, facilitator_recommended: bool,
     *     sessions_recorded: int, sessions_attended: int,
     *     rules_met: bool, ready: bool
     * }> keyed by enrolment id
     */
    public function evaluateMany(Collection $enrolments): array
    {
        $rules = $this->thresholds();
        $assessments = EnrolmentAssessment::query()->whereIn('enrolment_id', $enrolments->pluck('id'))->get()->keyBy('enrolment_id');

        // Sessions of the learners' cohorts where attendance was taken.
        $sessions = ClassSession::query()
            ->whereIn('cohort_id', $enrolments->pluck('cohort_id')->filter()->unique())
            ->whereHas('attendances')
            ->get(['id', 'cohort_id'])
            ->groupBy('cohort_id');

        $present = SessionAttendance::query()
            ->whereIn('enrolment_id', $enrolments->pluck('id'))
            ->where('present', true)
            ->whereIn('class_session_id', $sessions->flatten()->pluck('id'))
            ->get(['enrolment_id', 'class_session_id'])
            ->groupBy('enrolment_id');

        $results = [];

        foreach ($enrolments as $enrolment) {
            $assessment = $assessments->get($enrolment->id);
            $own = $enrolment->cohort_id !== null ? $sessions->get($enrolment->cohort_id) : null;
            $recorded = $own?->count() ?? 0;
            // Only the current cohort's sessions count, even if the learner was moved.
            $attended = $recorded === 0
                ? 0
                : ($present->get($enrolment->id)?->whereIn('class_session_id', $own->pluck('id')->all())->count() ?? 0);

            $rulesMet = ! in_array(false, self::criteria(
                $assessment?->completion_percent,
                $assessment?->average_grade,
                $recorded,
                $attended,
                (bool) $assessment?->capstone_approved,
                $rules,
            ), true);

            $recommended = (bool) $assessment?->facilitator_recommended;

            $results[$enrolment->id] = [
                'completion_percent' => $assessment?->completion_percent,
                'attendance_percent' => $recorded === 0 ? null : round($attended * 100 / $recorded, 1),
                'average_grade' => $assessment?->average_grade,
                'capstone_approved' => (bool) $assessment?->capstone_approved,
                'facilitator_recommended' => $recommended,
                'sessions_recorded' => $recorded,
                'sessions_attended' => $attended,
                'rules_met' => $rulesMet,
                'ready' => in_array($enrolment->status, self::STATUSES, true) && ($rulesMet || $recommended),
            ];
        }

        return $results;
    }

    /**
     * Whether each rule is met, from the learner's figures. The one place the rule maths lives: {@see evaluateMany()} uses
     * it for `rules_met`, and the student progress screen uses it to show which criteria are met.
     *
     * @param  array{min_completion: int, min_attendance: int, min_grade: int, require_capstone: bool}  $rules
     * @return array{completion: bool, attendance: bool, grade: bool, capstone: bool}
     */
    public static function criteria(?int $completion, ?int $grade, int $sessionsRecorded, int $sessionsAttended, bool $capstoneApproved, array $rules): array
    {
        $meets = static fn (?int $value, int $minimum): bool => $minimum === 0 || ($value !== null && $value >= $minimum);

        return [
            'completion' => $meets($completion, $rules['min_completion']),
            'attendance' => $rules['min_attendance'] === 0 || ($sessionsRecorded > 0 && $sessionsAttended * 100 >= $rules['min_attendance'] * $sessionsRecorded),
            'grade' => $meets($grade, $rules['min_grade']),
            'capstone' => ! $rules['require_capstone'] || $capstoneApproved,
        ];
    }

    /**
     * Learners who are ready and have never had a certificate (a revoked one is replaced by reissuing).
     *
     * @param  Builder<Enrolment>  $query
     * @return Builder<Enrolment>
     */
    public function scopeReady(Builder $query): Builder
    {
        $rules = $this->thresholds();
        $assessments = static fn () => EnrolmentAssessment::query()
            ->whereColumn('enrolment_assessments.enrolment_id', 'enrolments.id');

        return $query
            ->whereIn('enrolments.status', array_map(static fn (EnrolmentStatus $s): string => $s->value, self::STATUSES))
            ->whereNotIn('enrolments.id', Certificate::withTrashed()->whereNotNull('enrolment_id')->select('enrolment_id'))
            ->where(function (Builder $either) use ($rules, $assessments): void {
                $either->whereExists($assessments()->where('facilitator_recommended', true)->toBase())
                    ->orWhere(function (Builder $all) use ($rules, $assessments): void {
                        if ($rules['min_completion'] > 0) {
                            $all->whereExists($assessments()->where('completion_percent', '>=', $rules['min_completion'])->toBase());
                        }

                        if ($rules['min_grade'] > 0) {
                            $all->whereExists($assessments()->where('average_grade', '>=', $rules['min_grade'])->toBase());
                        }

                        if ($rules['require_capstone']) {
                            $all->whereExists($assessments()->where('capstone_approved', true)->toBase());
                        }

                        if ($rules['min_attendance'] > 0) {
                            $this->whereAttendance($all, $rules['min_attendance']);
                        }

                        // Every rule switched off: everyone in the allowed statuses qualifies.
                        $all->whereNotNull('enrolments.id');
                    });
            });
    }

    /**
     * @param  Builder<Enrolment>  $query
     */
    private function whereAttendance(Builder $query, int $minimum): void
    {
        $recorded = '(select count(*) from class_sessions cs where cs.cohort_id = enrolments.cohort_id'
            .' and exists (select 1 from session_attendances t where t.class_session_id = cs.id))';
        $attended = '(select count(*) from session_attendances a inner join class_sessions s on s.id = a.class_session_id'
            .' where a.enrolment_id = enrolments.id and s.cohort_id = enrolments.cohort_id and a.present = 1)';

        $query->whereRaw("{$recorded} > 0")
            ->whereRaw("{$attended} * 100 >= ? * {$recorded}", [$minimum]);
    }
}
