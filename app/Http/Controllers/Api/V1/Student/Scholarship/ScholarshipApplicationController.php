<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Student\Scholarship;

use App\Actions\Student\Scholarship\BuildScholarshipView;
use App\Actions\Student\Scholarship\FindScholarshipApplication;
use App\Actions\Student\Scholarship\ListOwnScholarshipApplications;
use App\Actions\Student\Scholarship\PresentAptitudeAttempt;
use App\Actions\Student\Scholarship\SaveAptitudeAnswer;
use App\Actions\Student\Scholarship\StartAptitudeAttempt;
use App\Actions\Student\Scholarship\SubmitAptitudeAttempt;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Student\Scholarship\SaveAnswerRequest;
use App\Http\Resources\Student\Scholarship\ScholarshipResource;
use App\Models\User;
use App\Support\ListQuery\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * My scholarship applications and the aptitude test, for a signed-in student. (People without an account use the
 * applicant routes, which prove ownership on every call.) Someone else's application is the same 404 as a missing one.
 */
class ScholarshipApplicationController extends ApiController
{
    public function __construct(private readonly FindScholarshipApplication $find) {}

    /**
     * My scholarship applications. Requires permission: student-scholarships.view.
     */
    public function index(Request $request, ListOwnScholarshipApplications $list, BuildScholarshipView $view): AnonymousResourceCollection
    {
        $page = ListQuery::paginate($list->query($this->student($request)), $request, $list->definition());
        $page->through(static fn ($application): array => $view->handle($application));

        return ScholarshipResource::collection($page);
    }

    /**
     * One of my scholarship applications: status, coverage, amount due and the issued code (only once awarded), and
     * what the test needs. Requires permission: student-scholarships.view.
     */
    public function show(string $reference, Request $request, BuildScholarshipView $view): ScholarshipResource
    {
        return new ScholarshipResource($view->handle($this->find->forStudent($this->student($request), $reference)));
    }

    /**
     * Start the aptitude test, or resume the one running (201 new, 200 resumed). Only while staff have sent it (409
     * `TEST_NOT_AVAILABLE`), when it is ready (`TEST_NOT_READY`) and attempts remain (`TEST_NO_ATTEMPTS_LEFT`). Returns
     * the questions WITHOUT correct answers. Requires permission: student-scholarships.take-test.
     */
    public function start(string $reference, Request $request, StartAptitudeAttempt $start, PresentAptitudeAttempt $present): JsonResponse
    {
        $student = $this->student($request);
        $result = $start->handle($this->find->forStudent($student, $reference), $student, $request->ip(), $request->userAgent());

        return response()->json(['data' => $present->handle($result['attempt'])], $result['created'] ? 201 : 200);
    }

    /**
     * One of my attempts: questions and saved answers while it is open (resume after a reload), the result once it is
     * submitted. Requires permission: student-scholarships.view.
     */
    public function attempt(string $reference, string $attempt, Request $request, PresentAptitudeAttempt $present): ScholarshipResource
    {
        $application = $this->find->forStudent($this->student($request), $reference);

        return new ScholarshipResource($present->handle($this->find->attempt($application, $attempt)));
    }

    /**
     * Save one answer at once. 409 `TEST_ATTEMPT_CLOSED` after `expires_at` or after submit; 422 for a position that is
     * not one of the question's options. Requires permission: student-scholarships.take-test.
     */
    public function answer(string $reference, string $attempt, string $question, SaveAnswerRequest $request, SaveAptitudeAnswer $save): JsonResponse
    {
        $application = $this->find->forStudent($this->student($request), $reference);
        $found = $this->find->attempt($application, $attempt);
        $savedAt = $save->handle($found, $question, (int) $request->validated('option'));

        return response()->json(['data' => [
            'question_id' => $question,
            'option' => (int) $request->validated('option'),
            'saved_at' => $savedAt->toIso8601String(),
            'expires_at' => $found->expires_at->toIso8601String(),
            'server_time' => now()->toIso8601String(),
        ]]);
    }

    /**
     * Submit and grade on the server. Idempotent: a repeat returns the same result. Passing does not award anything:
     * staff decide. Requires permission: student-scholarships.take-test.
     */
    public function submit(string $reference, string $attempt, Request $request, SubmitAptitudeAttempt $submit, PresentAptitudeAttempt $present): ScholarshipResource
    {
        $student = $this->student($request);
        $application = $this->find->forStudent($student, $reference);
        $graded = $submit->handle($application, $this->find->attempt($application, $attempt), $student, $request->ip(), $request->userAgent());

        return new ScholarshipResource($present->handle($graded));
    }

    private function student(Request $request): User
    {
        /** @var User $student */
        $student = $request->user();

        return $student;
    }
}
