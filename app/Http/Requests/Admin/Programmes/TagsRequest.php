<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Programmes;

use Illuminate\Foundation\Http\FormRequest;

class TagsRequest extends FormRequest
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
        return ProgrammeRules::tags('present');
    }
}
