<?php

declare(strict_types=1);

namespace App\Http\Requests\Scholarships;

use Illuminate\Foundation\Http\FormRequest;

class ListScholarshipsRequest extends FormRequest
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
            'programme' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function programmeSlug(): ?string
    {
        $slug = $this->validated('programme');

        return is_string($slug) && trim($slug) !== '' ? trim($slug) : null;
    }
}
