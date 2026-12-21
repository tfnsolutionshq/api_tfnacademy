<?php

declare(strict_types=1);

namespace App\Http\Requests\Student\Classroom;

use Illuminate\Foundation\Http\FormRequest;

class StoreReplyRequest extends FormRequest
{
    public const BODY_MAX = 1000;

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
            'body' => ['required', 'string', 'max:'.self::BODY_MAX],
            'attachment' => StorePostRequest::attachmentRules(),
        ];
    }
}
