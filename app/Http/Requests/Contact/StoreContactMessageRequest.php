<?php

declare(strict_types=1);

namespace App\Http\Requests\Contact;

use App\Enums\LookupGroup;
use App\Models\LookupOption;
use App\Rules\EmailAddress;
use App\Rules\GenericPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreContactMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if ($this->has('phone') && is_string($this->input('phone')) && trim($this->input('phone')) === '') {
            $updates['phone'] = null;
        }

        if ($this->has('topic') && is_string($this->input('topic'))) {
            $updates['topic'] = trim($this->input('topic'));
        }

        if ($this->has('message') && is_string($this->input('message'))) {
            $updates['message'] = trim($this->input('message'));
        }

        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'string', 'max:255', new EmailAddress],
            'phone' => ['nullable', 'string', new GenericPhone],
            'topic' => ['required', 'string', Rule::in($this->enabledTopics())],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'consent' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Enter your name.',
            'name.min' => 'Enter your name.',
            'email.required' => 'Enter an email address like name@example.com.',
            'topic.required' => 'Choose a topic.',
            'topic.in' => 'Choose one option.',
            'message.required' => 'Write a message of at least 10 characters.',
            'message.min' => 'Write a message of at least 10 characters.',
        ];
    }

    /**
     * @return list<string>
     */
    private function enabledTopics(): array
    {
        return LookupOption::query()
            ->forGroup(LookupGroup::ContactTopics)
            ->where('is_enabled', true)
            ->pluck('label')
            ->map(static fn (mixed $label): string => (string) $label)
            ->values()
            ->all();
    }
}
