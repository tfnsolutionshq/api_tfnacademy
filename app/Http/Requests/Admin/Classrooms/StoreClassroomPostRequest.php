<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Classrooms;

use App\Enums\ClassroomPostType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreClassroomPostRequest extends FormRequest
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
        $maxKb = (int) config('tfn.uploads.max_kb.image', 5120);

        return [
            'type' => ['required_without:parent_id', Rule::enum(ClassroomPostType::class)],
            'parent_id' => ['nullable', 'uuid'],
            'body' => ['required', 'string', 'max:10000'],
            'attachment' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf', "max:{$maxKb}"],
        ];
    }
}
