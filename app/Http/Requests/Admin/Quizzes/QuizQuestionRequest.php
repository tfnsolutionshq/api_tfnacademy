<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Quizzes;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * One multiple-choice question: two to six distinct options and the index (0 is the first) of the single correct one.
 */
class QuizQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'prompt' => ['required', 'string', 'max:1000'],
            'options' => ['required', 'array', 'min:2', 'max:6'],
            'options.*' => ['required', 'string', 'max:300'],
            'correct_index' => ['required', 'integer:strict', 'min:0', 'max:5'],
            'explanation' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $options = $this->input('options');

            if (! is_array($options) || $validator->errors()->has('options') || $validator->errors()->has('options.*')) {
                return;
            }

            $normalised = array_map(static fn (mixed $option): string => mb_strtolower(trim((string) $option)), array_values($options));

            if (count(array_unique($normalised)) !== count($normalised)) {
                $validator->errors()->add('options', 'Each option must be different.');
            }

            if (in_array('', $normalised, true)) {
                $validator->errors()->add('options', 'Options cannot be blank.');
            }

            $index = $this->input('correct_index');

            if (is_int($index) && $index >= count($options)) {
                $validator->errors()->add('correct_index', 'The correct answer must be one of the options.');
            }
        }];
    }
}
