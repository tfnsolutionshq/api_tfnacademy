<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Programmes;

use App\Models\ProgrammeCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProgrammeCategoryRequest extends FormRequest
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
        $category = $this->route('programmeCategory');
        $id = $category instanceof ProgrammeCategory ? $category->id : null;

        return [
            'name' => [
                $id === null ? 'required' : 'sometimes', 'string', 'max:150',
                Rule::unique('programme_categories', 'name')->ignore($id)->whereNull('deleted_at'),
            ],
            // Optional: made from the name when left out on create. Unique across deleted rows too (the index is).
            'slug' => [
                'sometimes', 'string', 'max:150', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('programme_categories', 'slug')->ignore($id),
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'icon' => ['sometimes', 'nullable', 'string', 'max:100'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ];
    }
}
