<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Content;

use App\Models\BlogCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BlogCategoryRequest extends FormRequest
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
        $category = $this->route('blogCategory');
        $id = $category instanceof BlogCategory ? $category->id : null;

        return [
            'name' => [$id === null ? 'required' : 'sometimes', 'string', 'max:150', Rule::unique('blog_categories', 'name')->ignore($id)],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ];
    }
}
