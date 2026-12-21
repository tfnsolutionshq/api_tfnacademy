<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Student\Quiz;

use App\Actions\Student\Learn\ResolveLearningItem;
use App\Actions\Student\Quiz\PresentQuizAttempt;
use App\Actions\Student\Quiz\ResolveQuizAttempt;
use App\Actions\Student\Quiz\SaveQuizAnswer;
use App\Actions\Student\Quiz\StartQuizAttempt;
use App\Actions\Student\Quiz\SubmitQuizAttempt;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Student\Learn\LearnRequest;
use App\Http\Requests\Student\Quiz\SaveAnswerRequest;
use App\Http\Resources\Student\Learn\LearnResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QuizController extends ApiController
{
    /**
     * Start an attempt, or resume the one in progress (201 new, 200 resumed). The server sets the clock, shuffles the
     * options and returns the questions WITHOUT correct answers. 409 `QUIZ_NO_ATTEMPTS_LEFT`, `QUIZ_ALREADY_PASSED`,
     * `ITEM_LOCKED`. Needs an active enrolment. Requires permission: student-quizzes.attempt.
     */
    public function start(string $item, LearnRequest $request, ResolveLearningItem $resolve, StartQuizAttempt $start, PresentQuizAttempt $present): JsonResponse
    {
        $student = $this->student($request);
        $cohortId = $request->input('cohort_id');
        $found = $resolve->handle($student, $item, is_string($cohortId) ? $cohortId : null);

        $result = $start->handle($student, $found['enrolment'], $found['item'], $request->ip(), $request->userAgent());

        return response()->json(['data' => $present->handle($result['attempt'], $found['item'])], $result['created'] ? 201 : 200);
    }

    /**
     * One of my attempts: questions and saved answers while it is open (resume after a reload), the result once it is
     * submitted. Requires permission: student-quizzes.view.
     */
    public function show(string $attempt, Request $request, ResolveQuizAttempt $resolve, PresentQuizAttempt $present): LearnResource
    {
        $found = $resolve->handle($this->student($request), $attempt);

        return new LearnResource($present->handle($found['attempt'], $found['item']));
    }

    /**
     * Save one answer at once. 409 `QUIZ_ATTEMPT_CLOSED` after `expires_at` or after submit; 422 for a position that is
     * not one of the question's options. Needs an active enrolment. Requires permission: student-quizzes.attempt.
     */
    public function answer(string $attempt, string $question, SaveAnswerRequest $request, ResolveQuizAttempt $resolve, SaveQuizAnswer $save): JsonResponse
    {
        $found = $resolve->handle($this->student($request), $attempt);
        $savedAt = $save->handle($found['enrolment'], $found['attempt'], $question, (int) $request->validated('option'));

        return response()->json(['data' => [
            'question_id' => $question,
            'option' => (int) $request->validated('option'),
            'saved_at' => $savedAt->toIso8601String(),
            'expires_at' => $found['attempt']->expires_at->toIso8601String(),
            'server_time' => now()->toIso8601String(),
        ]]);
    }

    /**
     * Submit and grade on the server. Idempotent: a repeat returns the same result. Also the way to finish at once when
     * the timer reaches zero. Needs an active enrolment. Requires permission: student-quizzes.attempt.
     */
    public function submit(string $attempt, Request $request, ResolveQuizAttempt $resolve, SubmitQuizAttempt $submit, PresentQuizAttempt $present): LearnResource
    {
        $student = $this->student($request);
        $found = $resolve->handle($student, $attempt);
        $graded = $submit->handle($student, $found['enrolment'], $found['attempt'], $request->ip(), $request->userAgent());

        return new LearnResource($present->handle($graded, $found['item']));
    }

    private function student(Request $request): User
    {
        /** @var User $student */
        $student = $request->user();

        return $student;
    }
}
