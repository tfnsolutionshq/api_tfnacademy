<?php

declare(strict_types=1);

namespace App\Http\Requests\Corporate;

use App\Enums\CorporateDeliveryPreference;
use App\Models\CorporateTrainingArea;
use App\Rules\EmailAddress;
use App\Rules\GenericPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreCorporateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if ($this->has('team_size') && (is_int($this->input('team_size')) || is_float($this->input('team_size')))) {
            $updates['team_size'] = (string) $this->input('team_size');
        } elseif ($this->has('team_size') && is_string($this->input('team_size'))) {
            $updates['team_size'] = trim($this->input('team_size'));
        }

        if ($this->has('delivery_preference') && is_string($this->input('delivery_preference'))) {
            $updates['delivery_preference'] = strtolower(trim($this->input('delivery_preference')));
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
            'organisation' => ['required', 'string', 'min:2', 'max:255'],
            'industry' => ['required', 'string', 'min:2', 'max:150'],
            'team_size' => ['required', 'string', 'min:1', 'max:100'],
            'training_areas' => ['required', 'array', 'min:1'],
            'training_areas.*' => ['required', 'string', 'max:150'],
            'delivery_preference' => ['required', 'string', Rule::enum(CorporateDeliveryPreference::class)],
            'contact_name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'string', 'max:255', new EmailAddress],
            'phone' => ['required', 'string', new GenericPhone],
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
            'organisation.required' => 'Enter your organisation name.',
            'organisation.min' => 'Enter your organisation name.',
            'industry.required' => 'Enter your industry.',
            'industry.min' => 'Enter your industry.',
            'team_size.required' => 'Enter your team size.',
            'training_areas.required' => 'Choose at least one training area.',
            'training_areas.array' => 'Choose at least one training area.',
            'training_areas.min' => 'Choose at least one training area.',
            'training_areas.*.required' => 'Choose a valid training area.',
            'delivery_preference.required' => 'Choose a delivery preference.',
            'delivery_preference.Illuminate\Validation\Rules\Enum' => 'Choose a valid delivery preference (on_site, online, or either).',
            'contact_name.required' => 'Enter a contact name.',
            'contact_name.min' => 'Enter a contact name.',
            'email.required' => 'Enter an email address like name@example.com.',
            'phone.required' => 'Enter a valid phone number with at least 8 digits.',
            'message.required' => 'Write a message of at least 10 characters.',
            'message.min' => 'Write a message of at least 10 characters.',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('training_areas')) {
                    return;
                }

                $areas = $this->input('training_areas');
                if (! is_array($areas) || $areas === []) {
                    return;
                }

                $activeAreas = CorporateTrainingArea::query()
                    ->active()
                    ->get(['slug', 'name']);

                $lookup = [];
                foreach ($activeAreas as $area) {
                    $lookup[strtolower($area->slug)] = $area->name;
                    $lookup[strtolower($area->name)] = $area->name;
                }

                foreach ($areas as $index => $value) {
                    if (! is_string($value) || ! isset($lookup[strtolower(trim($value))])) {
                        $validator->errors()->add(
                            "training_areas.{$index}",
                            'Choose a valid corporate training area.',
                        );
                    }
                }
            },
        ];
    }
}
