<?php

declare(strict_types=1);

namespace App\Http\Requests\Student\Applications;

use Illuminate\Foundation\Http\FormRequest;

class ApplyCodeRequest extends FormRequest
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
        return ['code' => ['required', 'string', 'max:50']];
    }
}
