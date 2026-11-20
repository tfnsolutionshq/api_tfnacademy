<?php

declare(strict_types=1);

namespace App\Http\Requests\Talent;

use Illuminate\Foundation\Http\FormRequest;

class ListTalentRequest extends FormRequest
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
            'programme' => ['nullable', 'string', 'max:64'],
            'filter' => ['nullable', 'array'],
            'filter.programme' => ['nullable', 'string', 'max:64'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', "max:{$maxPerPage}"],
        ];
    }

    public function programmeSlug(): ?string
    {
        $filterProgramme = $this->input('filter.programme');
        $raw = is_string($filterProgramme) && trim($filterProgramme) !== ''
            ? $filterProgramme
            : $this->input('programme');

        if (! is_string($raw)) {
            return null;
        }

        $trimmed = strtolower(trim($raw));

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
