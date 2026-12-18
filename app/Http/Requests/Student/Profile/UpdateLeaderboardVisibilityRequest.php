<?php

declare(strict_types=1);

namespace App\Http\Requests\Student\Profile;

use Illuminate\Foundation\Http\FormRequest;

class UpdateLeaderboardVisibilityRequest extends FormRequest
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
        return ['visible' => ['required', 'boolean']];
    }
}
