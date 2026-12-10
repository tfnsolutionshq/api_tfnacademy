<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Integrations;

use App\Enums\IntegrationCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IntegrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * On update, a field left out is kept and an explicit null clears an optional one.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:100'],
            'category' => [$required, Rule::enum(IntegrationCategory::class)],
            'enabled' => [$required, 'boolean'],
            'public_key' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'secret_key' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'webhook_url' => ['sometimes', 'nullable', 'url:https', 'max:2048'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
