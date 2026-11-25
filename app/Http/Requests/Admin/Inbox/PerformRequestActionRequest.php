<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use Illuminate\Foundation\Http\FormRequest;

class PerformRequestActionRequest extends FormRequest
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
        // Used by decline (reason) and mark-replied (what was said).
        return ['note' => ['nullable', 'string', 'max:2000']];
    }

    public function note(): ?string
    {
        $note = $this->validated('note');

        return is_string($note) && trim($note) !== '' ? trim($note) : null;
    }
}
