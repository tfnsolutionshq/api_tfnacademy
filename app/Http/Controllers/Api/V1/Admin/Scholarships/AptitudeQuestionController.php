<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Scholarships;

use App\Actions\Admin\Scholarships\SaveAptitudeQuestion;
use App\Actions\Admin\Scholarships\ShowAptitudeTest;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Quizzes\ReorderQuestionsRequest;
use App\Http\Requests\Admin\Scholarships\AptitudeQuestionRequest;
use App\Http\Resources\Admin\Scholarships\AptitudeTestResource;
use App\Models\AptitudeQuestion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Authoring of the one shared scholarship aptitude test: its questions. Staff see the correct answers here; applicants
 * never do. The pass mark, minutes and attempts are set through `PUT /admin/scholarship-test`.
 */
class AptitudeQuestionController extends AdminController
{
    /**
     * The rules and every question with its correct answer, and what is still missing before the test can be sent.
     * Requires permission: scholarships.view.
     */
    public function show(ShowAptitudeTest $show): AptitudeTestResource
    {
        return new AptitudeTestResource($show->handle());
    }

    /**
     * Add a question (up to 50). Requires permission: scholarships.update.
     */
    public function store(AptitudeQuestionRequest $request, SaveAptitudeQuestion $save, ShowAptitudeTest $show): JsonResponse
    {
        /** @var array{prompt: string, options: list<string>, correct_index: int} $data */
        $data = $request->validated();
        $save->create($this->actor($request), $data);

        return (new AptitudeTestResource($show->handle()))->response()->setStatusCode(201);
    }

    /**
     * Replace a question. Applies to attempts started afterwards. Requires permission: scholarships.update.
     */
    public function update(AptitudeQuestionRequest $request, AptitudeQuestion $aptitudeQuestion, SaveAptitudeQuestion $save, ShowAptitudeTest $show): AptitudeTestResource
    {
        /** @var array{prompt: string, options: list<string>, correct_index: int} $data */
        $data = $request->validated();
        $save->update($this->actor($request), $aptitudeQuestion, $data);

        return new AptitudeTestResource($show->handle());
    }

    /**
     * Remove a question. Attempts already started keep what they were shown. Requires permission: scholarships.update.
     */
    public function destroy(Request $request, AptitudeQuestion $aptitudeQuestion, SaveAptitudeQuestion $save): JsonResponse
    {
        $save->delete($this->actor($request), $aptitudeQuestion);

        return response()->json(null, 204);
    }

    /**
     * List every question in the new order. Requires permission: scholarships.update.
     */
    public function reorder(ReorderQuestionsRequest $request, SaveAptitudeQuestion $save, ShowAptitudeTest $show): AptitudeTestResource
    {
        /** @var list<string> $ids */
        $ids = $request->validated('question_ids');
        $save->reorder($this->actor($request), $ids);

        return new AptitudeTestResource($show->handle());
    }
}
