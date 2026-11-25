<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use Illuminate\Foundation\Http\FormRequest;

class AssignRequestRequest extends FormRequest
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
        // `null` removes the owner.
        return ['owner_id' => ['present', 'nullable', 'uuid']];
    }

    public function ownerId(): ?string
    {
        $id = $this->validated('owner_id');

        return is_string($id) ? $id : null;
    }
}
