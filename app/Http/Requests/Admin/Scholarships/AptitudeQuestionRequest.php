<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Scholarships;

use App\Http\Requests\Admin\Quizzes\QuizQuestionRequest;

/**
 * One multiple-choice question of the aptitude test: two to six distinct options and the index (0 is the first) of the
 * single correct one. Same rules as a lesson quiz question, without an explanation (applicants never see answers).
 */
class AptitudeQuestionRequest extends QuizQuestionRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['explanation']);

        return $rules;
    }
}
