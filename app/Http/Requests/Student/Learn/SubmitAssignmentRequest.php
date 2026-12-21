<?php

declare(strict_types=1);

namespace App\Http\Requests\Student\Learn;

use App\Rules\HttpUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SubmitAssignmentRequest extends FormRequest
{
    public const NOTES_MAX = 5000;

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
            'cohort_id' => ['sometimes', 'uuid'],
            'notes' => ['nullable', 'string', 'max:'.self::NOTES_MAX],
            'link' => ['nullable', 'string', new HttpUrl],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $notes = $this->input('notes');
                $link = $this->input('link');

                $blank = static fn (mixed $value): bool => $value === null || (is_string($value) && trim($value) === '');

                if ($blank($notes) && $blank($link)) {
                    $validator->errors()->add('notes', 'Add some notes or a link to your work.');
                }
            },
        ];
    }
}
