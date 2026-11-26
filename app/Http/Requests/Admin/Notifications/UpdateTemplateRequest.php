<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Notifications;

use App\Models\NotificationTemplate;
use App\Support\Templates\TemplateRenderer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateTemplateRequest extends FormRequest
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
            'subject' => ['sometimes', 'required', 'string', 'max:200'],
            'body' => ['sometimes', 'required', 'string', 'max:5000'],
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
                $template = $this->route('notificationTemplate');

                if (! $template instanceof NotificationTemplate) {
                    return;
                }

                foreach (['subject', 'body'] as $field) {
                    $text = $this->input($field);

                    if (! is_string($text)) {
                        continue;
                    }

                    $unknown = array_diff(TemplateRenderer::placeholders($text), $template->key->placeholders());

                    foreach ($unknown as $name) {
                        $validator->errors()->add($field, "{{{$name}}} is not available in this message.");
                    }

                    if (TemplateRenderer::hasMalformedBraces($text)) {
                        $validator->errors()->add($field, 'A placeholder is not written correctly. Use {{name}}.');
                    }
                }

                $body = $this->input('body');

                if (is_string($body)) {
                    foreach (array_diff($template->key->requiredPlaceholders(), TemplateRenderer::placeholders($body)) as $name) {
                        $validator->errors()->add('body', "This message must keep {{{$name}}}.");
                    }
                }

                if ($this->has('automatic_enabled') && ! $template->key->isScheduled()) {
                    $validator->errors()->add('automatic_enabled', 'This message is not sent on a schedule.');
                }
            },
        ];
    }
}
