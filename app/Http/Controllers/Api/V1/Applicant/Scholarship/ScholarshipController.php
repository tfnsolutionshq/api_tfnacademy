<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Applicant\Scholarship;

use App\Actions\Student\Scholarship\BuildScholarshipView;
use App\Actions\Student\Scholarship\FindScholarshipApplication;
use App\Actions\Student\Scholarship\PresentAptitudeAttempt;
use App\Actions\Student\Scholarship\SaveAptitudeAnswer;
use App\Actions\Student\Scholarship\StartAptitudeAttempt;
use App\Actions\Student\Scholarship\SubmitAptitudeAttempt;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Applicant\Scholarship\SaveAnswerRequest;
use App\Http\Requests\Applications\LookupApplicationStatusRequest;
use App\Http\Resources\Applicant\Scholarship\ScholarshipResource;
use App\Models\Application;
use Illuminate\Http\JsonResponse;

/**
 * No account: every call proves ownership with the application's email or status token (never optional). The test is
 * the same one a signed-in student takes, through the same actions.
 */
class ScholarshipController extends ApiController
{
    public function __construct(private readonly FindScholarshipApplication $find) {}

    /**
     * Status, coverage, amount due and the issued code (only once awarded), and what the test needs.
     */
    public function show(string $reference, LookupApplicationStatusRequest $request, BuildScholarshipView $view): ScholarshipResource
    {
        return new ScholarshipResource($view->handle($this->application($reference, $request)));
    }

    /**
     * Start the aptitude test, or resume the one running (201 new, 200 resumed). 409 `TEST_NOT_AVAILABLE` until staff
     * send it, `TEST_NOT_READY`, `TEST_NO_ATTEMPTS_LEFT`.
     */
    public function start(string $reference, LookupApplicationStatusRequest $request, StartAptitudeAttempt $start, PresentAptitudeAttempt $present): JsonResponse
    {
        $result = $start->handle($this->application($reference, $request), null, $request->ip(), $request->userAgent());

        return response()->json(['data' => $present->handle($result['attempt'])], $result['created'] ? 201 : 200);
    }

    /**
     * One of the attempts of this application: questions and saved answers while open, the result once submitted.
     */
    public function attempt(string $reference, string $attempt, LookupApplicationStatusRequest $request, PresentAptitudeAttempt $present): ScholarshipResource
    {
        $application = $this->application($reference, $request);

        return new ScholarshipResource($present->handle($this->find->attempt($application, $attempt)));
    }

    /**
     * Save one answer at once. 409 `TEST_ATTEMPT_CLOSED` after `expires_at` or after submit.
     */
    public function answer(string $reference, string $attempt, string $question, SaveAnswerRequest $request, SaveAptitudeAnswer $save): JsonResponse
    {
        $application = $this->application($reference, $request);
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
     * Submit and grade on the server. Idempotent. Passing does not award anything: staff decide.
     */
    public function submit(string $reference, string $attempt, LookupApplicationStatusRequest $request, SubmitAptitudeAttempt $submit, PresentAptitudeAttempt $present): ScholarshipResource
    {
        $application = $this->application($reference, $request);
        $graded = $submit->handle($application, $this->find->attempt($application, $attempt), null, $request->ip(), $request->userAgent());

        return new ScholarshipResource($present->handle($graded));
    }

    private function application(string $reference, LookupApplicationStatusRequest $request): Application
    {
        return $this->find->forApplicant($reference, $request->applicantEmail(), $request->statusToken());
    }
}
