<?php

declare(strict_types=1);

namespace App\Http\Requests\Programmes;

use Illuminate\Foundation\Http\FormRequest;

class ListCertificationsRequest extends FormRequest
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
            'q' => ['nullable', 'string', 'max:200'],
            'category' => ['nullable', 'string', 'max:64'],
            'programme' => ['nullable', 'string', 'max:200'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', "max:{$maxPerPage}"],
        ];
    }

    public function searchQuery(): ?string
    {
        return $this->trimmed('q');
    }

    public function categorySlug(): ?string
    {
        return $this->trimmed('category');
    }

    public function programmeSlug(): ?string
    {
        return $this->trimmed('programme');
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

    private function trimmed(string $key): ?string
    {
        $raw = $this->input($key);

        if (! is_string($raw)) {
            return null;
        }

        $trimmed = trim($raw);

        return $trimmed !== '' ? $trimmed : null;
    }
}
