<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Quizzes;

use App\Actions\Admin\Quizzes\DeleteQuizQuestion;
use App\Actions\Admin\Quizzes\ReorderQuizQuestions;
use App\Actions\Admin\Quizzes\SaveQuizQuestion;
use App\Actions\Admin\Quizzes\SaveQuizSettings;
use App\Actions\Admin\Quizzes\ShowQuiz;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Quizzes\QuizQuestionRequest;
use App\Http\Requests\Admin\Quizzes\QuizSettingsRequest;
use App\Http\Requests\Admin\Quizzes\ReorderQuestionsRequest;
use App\Http\Resources\Admin\Quizzes\QuizResource;
use App\Models\LevelModule;
use App\Models\ModuleItem;
use App\Models\Programme;
use App\Models\ProgrammeLevel;
use App\Models\QuizQuestion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Authoring of a quiz item: its rules and its questions. Staff see the correct answers here; learners never do.
 */
class QuizController extends AdminController
{
    /**
     * The rules and every question with its correct answer, and what is still missing before it can be published.
     * Requires permission: programmes.view.
     */
    public function show(Request $request, Programme $programme, ProgrammeLevel $level, LevelModule $module, ModuleItem $item, ShowQuiz $show): QuizResource
    {
        return new QuizResource($show->handle($item));
    }

    /**
     * Time limit (minutes), pass mark (percent), attempt limit (empty = unlimited) and whether review is allowed.
     * Requires permission: programmes.update.
     */
    public function update(QuizSettingsRequest $request, Programme $programme, ProgrammeLevel $level, LevelModule $module, ModuleItem $item, SaveQuizSettings $save, ShowQuiz $show): QuizResource
    {
        /** @var array<string, mixed> $data */
        $data = $request->validated();

        return new QuizResource($show->handle($save->handle($this->actor($request), $item, $data)));
    }

    /**
     * Add a question (up to 50). Requires permission: programmes.update.
     */
    public function storeQuestion(QuizQuestionRequest $request, Programme $programme, ProgrammeLevel $level, LevelModule $module, ModuleItem $item, SaveQuizQuestion $save, ShowQuiz $show): JsonResponse
    {
        /** @var array{prompt: string, options: list<string>, correct_index: int, explanation?: string|null} $data */
        $data = $request->validated();
        $save->create($this->actor($request), $item, $data);

        return (new QuizResource($show->handle($item->refresh())))->response()->setStatusCode(201);
    }

    /**
     * Replace a question. Applies to attempts started afterwards. Requires permission: programmes.update.
     */
    public function updateQuestion(QuizQuestionRequest $request, Programme $programme, ProgrammeLevel $level, LevelModule $module, ModuleItem $item, QuizQuestion $question, SaveQuizQuestion $save, ShowQuiz $show): QuizResource
    {
        /** @var array{prompt: string, options: list<string>, correct_index: int, explanation?: string|null} $data */
        $data = $request->validated();
        $save->update($this->actor($request), $item, $question, $data);

        return new QuizResource($show->handle($item->refresh()));
    }

    /**
     * 409 when it is the last question of a published quiz. Requires permission: programmes.update.
     */
    public function destroyQuestion(Request $request, Programme $programme, ProgrammeLevel $level, LevelModule $module, ModuleItem $item, QuizQuestion $question, DeleteQuizQuestion $delete): JsonResponse
    {
        $delete->handle($this->actor($request), $item, $question);

        return response()->json(null, 204);
    }

    /**
     * List every question in the new order. Requires permission: programmes.update.
     */
    public function reorder(ReorderQuestionsRequest $request, Programme $programme, ProgrammeLevel $level, LevelModule $module, ModuleItem $item, ReorderQuizQuestions $reorder, ShowQuiz $show): QuizResource
    {
        /** @var list<string> $ids */
        $ids = $request->validated('question_ids');
        $reorder->handle($this->actor($request), $item, $ids);

        return new QuizResource($show->handle($item->refresh()));
    }
}
