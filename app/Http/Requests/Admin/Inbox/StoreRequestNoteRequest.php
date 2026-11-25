<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use Illuminate\Foundation\Http\FormRequest;

class StoreRequestNoteRequest extends FormRequest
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
        return ['body' => ['required', 'string', 'max:5000']];
    }
}
