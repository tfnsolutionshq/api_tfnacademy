<?php

declare(strict_types=1);

namespace App\Http\Requests\Careers;

use Illuminate\Foundation\Http\FormRequest;

class ListCareerRolesRequest extends FormRequest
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
        return [
            'department' => ['nullable', 'string', 'max:100'],
            'filter' => ['nullable', 'array'],
            'filter.department' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function department(): ?string
    {
        $filterDepartment = $this->input('filter.department');
        $raw = is_string($filterDepartment) && trim($filterDepartment) !== ''
            ? $filterDepartment
            : $this->input('department');

        if (! is_string($raw)) {
            return null;
        }

        $trimmed = trim($raw);

        return $trimmed !== '' ? $trimmed : null;
    }
}
