<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Students;

use App\Actions\Admin\People\AccountBoundary;
use App\Actions\Admin\People\SendAccountLink;
use App\Actions\Admin\Staff\SetStaffActive;
use App\Actions\Admin\Students\CreateStudent;
use App\Actions\Admin\Students\EnrolStudent;
use App\Actions\Admin\Students\ListStudents;
use App\Enums\ApiErrorCode;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Students\EnrolStudentRequest;
use App\Http\Requests\Admin\Students\StoreStudentRequest;
use App\Http\Resources\Admin\StudentResource;
use App\Models\Cohort;
use App\Models\Programme;
use App\Models\User;
use App\Notifications\PasswordResetByAdminNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StudentController extends AdminController
{
    /**
     * List students with their derived status. Requires permission: students.view-any.
     */
    public function index(Request $request, ListStudents $list): AnonymousResourceCollection
    {
        return $this->paginated($list->query(), $request, $list->definition(), StudentResource::class);
    }

    /**
     * Show a student and their enrolments. Requires permission: students.view.
     */
    public function show(User $student): StudentResource
    {
        return $this->resource($student);
    }

    /**
     * Create a student account. 409 (with `student_id`) when one exists. Requires permission: students.create.
     */
    public function store(StoreStudentRequest $request, CreateStudent $create): JsonResponse
    {
        /** @var array{name: string, email: string, phone?: string|null} $data */
        $data = $request->validated();
        $existing = $create->existingStudent($data['email']);

        if ($existing !== null) {
            $message = 'A student with this email address already exists.';

            return response()->json([
                'message' => $message,
                'errors' => ['email' => [$message]],
                'code' => ApiErrorCode::Conflict->value,
                'student_id' => $existing->id,
            ], 409);
        }

        return $this->created($this->resource($create->handle($this->actor($request), $data)));
    }

    /**
     * Assign a programme and optionally a cohort. Requires permissions: students.update, cohorts.manage-seats.
     */
    public function enrol(EnrolStudentRequest $request, User $student, EnrolStudent $enrol): JsonResponse
    {
        $cohortId = $request->validated('cohort_id');

        $enrol->handle(
            $this->actor($request),
            $student,
            Programme::query()->findOrFail((string) $request->validated('programme_id')),
            is_string($cohortId) ? Cohort::query()->findOrFail($cohortId) : null,
            $request->validated(),
        );

        return $this->created($this->resource($student));
    }

    /**
     * Email a password reset link and revoke tokens. Requires permission: students.update.
     */
    public function resetPassword(Request $request, User $student, AccountBoundary $boundary, SendAccountLink $link): StudentResource
    {
        $boundary->assertOnly($student, AccountBoundary::STUDENT);
        $link->reset($this->actor($request), $student, 'student', static fn (string $token): PasswordResetByAdminNotification => new PasswordResetByAdminNotification($token));

        return $this->resource($student);
    }

    /**
     * Re-activate a student account. Requires permission: students.update.
     */
    public function activate(Request $request, User $student, AccountBoundary $boundary, SetStaffActive $setActive): StudentResource
    {
        $boundary->assertOnly($student, AccountBoundary::STUDENT);

        return $this->resource($setActive->handle($this->actor($request), $student, true, 'student'));
    }

    /**
     * Deactivate a student account and revoke its tokens. Requires permission: students.update.
     */
    public function deactivate(Request $request, User $student, AccountBoundary $boundary, SetStaffActive $setActive): StudentResource
    {
        $boundary->assertOnly($student, AccountBoundary::STUDENT);

        return $this->resource($setActive->handle($this->actor($request), $student, false, 'student'));
    }

    private function resource(User $student): StudentResource
    {
        return new StudentResource($student->load(ListStudents::RELATIONS));
    }
}
