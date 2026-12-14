<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Content;

use App\Models\VideoCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VideoCategoryRequest extends FormRequest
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
        $category = $this->route('videoCategory');
        $id = $category instanceof VideoCategory ? $category->id : null;

        return [
            'name' => [$id === null ? 'required' : 'sometimes', 'string', 'max:100', Rule::unique('video_categories', 'name')->ignore($id)],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ];
    }
}
