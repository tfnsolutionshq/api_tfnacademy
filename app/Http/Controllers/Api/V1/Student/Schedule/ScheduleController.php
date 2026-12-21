<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Student\Schedule;

use App\Actions\Student\Schedule\AttendanceStatuses;
use App\Actions\Student\Schedule\AttendanceSummary;
use App\Actions\Student\Schedule\BuildCalendar;
use App\Actions\Student\Schedule\ListSchedule;
use App\Actions\Student\Schedule\OwnSchedule;
use App\Actions\Student\Schedule\SessionPresenter;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\Student\Schedule\ScheduleResource;
use App\Models\ClassSession;
use App\Models\User;
use App\Support\ListQuery\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/**
 * The learner's class schedule: only sessions of cohorts they are enrolled in (active, or completed for reading).
 */
class ScheduleController extends ApiController
{
    public function __construct(
        private readonly OwnSchedule $own,
        private readonly SessionPresenter $presenter,
        private readonly AttendanceStatuses $attendance,
    ) {}

    /**
     * Sessions that have not finished yet, earliest first. `?q=` (title, location), `filter[cohort_id|mode|from|to]`,
     * `sort=starts_at|-starts_at`, `page`, `per_page` (default 15, max 100); anything else is 422. The meeting link is
     * null until its window opens. Requires permission: student-schedule.view.
     */
    public function upcoming(Request $request, ListSchedule $list): AnonymousResourceCollection
    {
        return $this->page($request, $list, 'upcoming');
    }

    /**
     * Sessions that have ended, newest first, each with my own attendance (`present`, `absent`, or `not_recorded` when
     * attendance was never taken for that session). Same query options as upcoming. Requires permission:
     * student-schedule.view.
     */
    public function past(Request $request, ListSchedule $list): AnonymousResourceCollection
    {
        return $this->page($request, $list, 'past');
    }

    /**
     * One session of one of my cohorts. Anyone else's, or an unknown id, is 404. Requires permission:
     * student-schedule.view.
     */
    public function show(string $session, Request $request): ScheduleResource
    {
        $enrolments = $this->own->enrolments($this->student($request));
        $found = $this->own->find($enrolments, $session);

        return new ScheduleResource($this->presenter->handle($found, $this->attendance->handle([$found], $enrolments)[$found->id] ?? null));
    }

    /**
     * The session as an .ics file (UTC times, CRLF lines). The meeting link is included only inside its window.
     * Requires permission: student-schedule.view.
     */
    public function calendar(string $session, Request $request, BuildCalendar $calendar): Response
    {
        $found = $this->own->find($this->own->enrolments($this->student($request)), $session);
        $name = Str::slug($found->title) ?: 'class';

        return response($calendar->handle([$found], true), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'-'.$found->starts_at->utc()->format('Ymd').'.ics"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * My attendance per cohort: sessions where attendance was taken, how many I attended, and the percentage, counted
     * the way certificates count it. Requires permission: student-schedule.view.
     */
    public function summary(Request $request, AttendanceSummary $summary): ScheduleResource
    {
        return new ScheduleResource(['cohorts' => $summary->handle($this->own->enrolments($this->student($request)))]);
    }

    private function page(Request $request, ListSchedule $list, string $when): AnonymousResourceCollection
    {
        $enrolments = $this->own->enrolments($this->student($request));
        $page = ListQuery::paginate($list->query($enrolments, $when), $request, $list->definition($when));
        /** @var list<ClassSession> $items */
        $items = $page->items();
        $marks = $this->attendance->handle($items, $enrolments);

        /** @var LengthAwarePaginator<int, array<string, mixed>> $rows */
        $rows = $page->through(fn (ClassSession $session): array => $this->presenter->handle($session, $when === 'past' ? ($marks[$session->id] ?? null) : null));

        return ScheduleResource::collection($rows);
    }

    private function student(Request $request): User
    {
        /** @var User $student */
        $student = $request->user();

        return $student;
    }
}
