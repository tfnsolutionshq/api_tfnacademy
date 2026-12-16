<?php

declare(strict_types=1);

namespace App\Actions\Admin\Notifications;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\AuditKind;
use App\Enums\EnrolmentStatus;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Notifications\CustomTemplateNotification;
use App\Support\Templates\TemplateRenderer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Sends a staff-created template to students. The same wording reaches a student at most once a day.
 */
final class SendTemplate
{
    private const COHORT_PLACEHOLDERS = ['programme', 'cohort_name', 'start_date'];

    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  array{cohort_id?: string, student_ids?: list<string>}  $data
     * @return array{queued: int, skipped: int}
     */
    public function handle(User $actor, NotificationTemplate $template, array $data): array
    {
        if ($template->system() !== null) {
            throw new ConflictHttpException('Built-in messages are sent automatically.');
        }

        if ($template->enabledChannels() === []) {
            throw new ConflictHttpException('Every channel is switched off for this message.');
        }

        $cohort = isset($data['cohort_id']) ? Cohort::query()->with('programme')->findOrFail($data['cohort_id']) : null;
        $used = TemplateRenderer::placeholders($template->subject.' '.$template->body);

        if ($cohort === null && array_intersect($used, self::COHORT_PLACEHOLDERS) !== []) {
            throw ValidationException::withMessages(['cohort_id' => 'This message mentions a programme or cohort, so send it to a cohort.']);
        }

        [$students, $skipped] = $cohort !== null ? $this->cohortStudents($cohort) : $this->chosenStudents($data['student_ids'] ?? []);

        return DB::transaction(function () use ($actor, $template, $cohort, $students, $skipped): array {
            $queued = 0;

            foreach ($students as $student) {
                if (! $this->claim($template, $cohort, $student)) {
                    $skipped++;

                    continue;
                }

                $student->notify((new CustomTemplateNotification(
                    $template->key,
                    $template->subject,
                    $template->body,
                    $template->channels,
                    $cohort?->programme?->name,
                    $cohort?->name,
                    $cohort?->start_date?->format('d F Y'),
                ))->afterCommit());

                $queued++;
            }

            $this->audit->record(
                actor: $actor,
                action: 'settings.template_sent',
                target: $template,
                metadata: ['key' => $template->key, 'cohort_id' => $cohort?->id, 'queued' => $queued, 'skipped' => $skipped],
                text: "Sent the \"{$template->label()}\" message to {$queued} student(s)",
                kind: AuditKind::System,
            );

            return ['queued' => $queued, 'skipped' => $skipped];
        });
    }

    /**
     * Active learners in the cohort. Those without a usable account count as skipped.
     *
     * @return array{list<User>, int}
     */
    private function cohortStudents(Cohort $cohort): array
    {
        $userIds = Enrolment::query()
            ->where('cohort_id', $cohort->id)
            ->where('status', EnrolmentStatus::Active->value)
            ->pluck('user_id');

        $students = User::query()->whereKey($userIds->filter()->unique()->all())->where('is_active', true)->get()->values()->all();

        return [$students, $userIds->count() - count($students)];
    }

    /**
     * @param  list<string>  $ids
     * @return array{list<User>, int}
     */
    private function chosenStudents(array $ids): array
    {
        $found = User::query()->students()->whereKey($ids)->get();

        if ($found->count() !== count($ids)) {
            throw ValidationException::withMessages(['student_ids' => 'One or more of these are not students.']);
        }

        $students = $found->where('is_active', true)->values()->all();

        return [$students, count($ids) - count($students)];
    }

    private function claim(NotificationTemplate $template, ?Cohort $cohort, User $student): bool
    {
        $parts = [$template->id, $student->id, $cohort?->id, $template->subject, $template->body, now('Africa/Lagos')->toDateString()];

        return DB::table('reminder_claims')->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'claim_key' => 'custom:'.sha1(implode('|', $parts)),
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }
}
