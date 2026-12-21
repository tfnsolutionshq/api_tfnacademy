<?php

declare(strict_types=1);

namespace App\Http\Requests\Student\Classroom;

use App\Enums\ClassroomPostType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A new top-level post. Learners may start a question or a discussion; an announcement is not on offer.
 */
class StorePostRequest extends FormRequest
{
    public const BODY_MAX = 2000;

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
            'type' => ['required', 'string', Rule::in([ClassroomPostType::Question->value, ClassroomPostType::Discussion->value])],
            'body' => ['required', 'string', 'max:'.self::BODY_MAX],
            'attachment' => self::attachmentRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['type.in' => 'You can post a question or a discussion.'];
    }

    /**
     * One image (JPG, PNG, WebP) or PDF, checked by its real content. The size limit is the smaller of the image and PDF
     * limits; the upload service checks again per kind.
     *
     * @return list<string>
     */
    public static function attachmentRules(): array
    {
        $maxKb = min((int) config('tfn.uploads.max_kb.image', 5120), (int) config('tfn.uploads.max_kb.pdf', 5120));

        return ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf', "max:{$maxKb}"];
    }
}
