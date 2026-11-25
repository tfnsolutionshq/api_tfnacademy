<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use App\Enums\InboxStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeRequestStatusRequest extends FormRequest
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
        return ['status' => ['required', Rule::enum(InboxStatus::class)]];
    }

    public function status(): InboxStatus
    {
        return InboxStatus::from((string) $this->validated('status'));
    }
}
