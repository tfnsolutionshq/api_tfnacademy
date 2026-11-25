<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Sessions;

use App\Actions\Admin\Sessions\DeleteSession;
use App\Actions\Admin\Sessions\ListSessions;
use App\Actions\Admin\Sessions\RecordAttendance;
use App\Actions\Admin\Sessions\SaveSession;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Sessions\RecordAttendanceRequest;
use App\Http\Requests\Admin\Sessions\SaveSessionRequest;
use App\Http\Resources\Admin\SessionResource;
use App\Models\ClassSession;
use App\Models\Cohort;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SessionController extends AdminController
{
    /**
     * List a cohort's sessions. Requires permission: sessions.view-any.
     */
    public function index(Request $request, Cohort $cohort, ListSessions $list): AnonymousResourceCollection
    {
        return $this->paginated($list->query($cohort), $request, $list->definition(), SessionResource::class);
    }

    /**
     * Show a session with attendance. Requires permission: sessions.view.
     */
    public function show(Cohort $cohort, ClassSession $session): SessionResource
    {
        return new SessionResource($session->load('attendances'));
    }

    /**
     * Schedule a session. Requires permission: sessions.create.
     */
    public function store(SaveSessionRequest $request, Cohort $cohort, SaveSession $save): JsonResponse
    {
        return $this->created(new SessionResource($save->handle($this->actor($request), $cohort, $request->validated())));
    }

    /**
     * Update a session. Requires permission: sessions.update.
     */
    public function update(SaveSessionRequest $request, Cohort $cohort, ClassSession $session, SaveSession $save): SessionResource
    {
        return new SessionResource($save->handle($this->actor($request), $cohort, $request->validated(), $session));
    }

    /**
     * Delete a session without attendance. Requires permission: sessions.delete.
     */
    public function destroy(Request $request, Cohort $cohort, ClassSession $session, DeleteSession $delete): JsonResponse
    {
        $delete->handle($this->actor($request), $session);

        return $this->noContent();
    }

    /**
     * Record who attended. Requires permission: sessions.record-attendance.
     */
    public function attendance(
        RecordAttendanceRequest $request,
        Cohort $cohort,
        ClassSession $session,
        RecordAttendance $record,
    ): SessionResource {
        /** @var list<array{enrolment_id: string, present: bool}> $rows */
        $rows = $request->validated('attendance');

        $record->handle($this->actor($request), $session, $rows);

        return new SessionResource($session->load('attendances'));
    }
}
