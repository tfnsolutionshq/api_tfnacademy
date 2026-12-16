<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Notifications;

use App\Enums\TemplateKey;
use App\Support\Templates\TemplateRenderer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreTemplateRequest extends FormRequest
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
        return [
            'key' => [
                'required', 'string', 'max:50', 'regex:/^[a-z][a-z0-9_]*$/',
                Rule::notIn(array_column(TemplateKey::cases(), 'value')),
                Rule::unique('notification_templates', 'key'),
            ],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            'automatic_enabled' => ['sometimes', 'required', 'boolean'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                foreach (['subject', 'body'] as $field) {
                    $text = $this->input($field);

                    if (! is_string($text)) {
                        continue;
                    }

                    foreach (array_diff(TemplateRenderer::placeholders($text), TemplateKey::CUSTOM_PLACEHOLDERS) as $name) {
                        $validator->errors()->add($field, "{{{$name}}} is not available in this message.");
                    }

                    if (TemplateRenderer::hasMalformedBraces($text)) {
                        $validator->errors()->add($field, 'A placeholder is not written correctly. Use {{name}}.');
                    }
                }
            },
        ];
    }
}
