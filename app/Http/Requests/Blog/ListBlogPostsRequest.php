<?php

declare(strict_types=1);

namespace App\Http\Requests\Blog;

use Illuminate\Foundation\Http\FormRequest;

class ListBlogPostsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $maxPerPage = (int) config('tfn.pagination.max', 100);

        return [
            'category' => ['nullable', 'string', 'max:100'],
            'filter' => ['nullable', 'array'],
            'filter.category' => ['nullable', 'string', 'max:100'],
            'q' => ['nullable', 'string', 'max:200'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', "max:{$maxPerPage}"],
        ];
    }

    public function categorySlug(): ?string
    {
        $filterCategory = $this->input('filter.category');
        $raw = is_string($filterCategory) && trim($filterCategory) !== ''
            ? $filterCategory
            : $this->input('category');

        if (! is_string($raw)) {
            return null;
        }

        $trimmed = strtolower(trim($raw));

        return $trimmed !== '' ? $trimmed : null;
    }

    public function searchQuery(): ?string
    {
        $raw = $this->input('q');

        if (! is_string($raw)) {
            return null;
        }

        $trimmed = trim($raw);

        return $trimmed !== '' ? $trimmed : null;
    }

    public function perPage(): int
    {
        $default = (int) config('tfn.pagination.default', 15);
        $max = (int) config('tfn.pagination.max', 100);
        $requested = (int) ($this->input('per_page') ?? $default);

        return max(1, min($max, $requested));
    }

    public function page(): int
    {
        return max(1, (int) ($this->input('page') ?? 1));
    }
}
