<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Content;

use Illuminate\Foundation\Http\FormRequest;

class PublishContentRequest extends FormRequest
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
        // A future date schedules a blog article; other collections publish immediately.
        return $this->route('collection') === 'blog' ? ['published_at' => ['nullable', 'date']] : [];
    }
}
