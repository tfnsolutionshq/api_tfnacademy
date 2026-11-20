<?php

declare(strict_types=1);

namespace App\Http\Requests\Hub;

use App\Actions\Hub\CalculateHubBooking;
use App\Enums\HubPlan;
use App\Rules\EmailAddress;
use App\Rules\GenericPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

class StoreHubBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        foreach (['space', 'plan', 'start_date', 'start_time', 'name', 'email', 'phone', 'notes'] as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $trimmed = trim($value);
                $updates[$field] = in_array($field, ['space', 'plan'], true)
                    ? strtolower($trimmed)
                    : $trimmed;
            }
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
            'space' => ['required', 'string', 'max:50'],
            'plan' => ['required', 'string', Rule::enum(HubPlan::class)],
            'units' => ['required', 'integer', 'min:1'],
            'guests' => ['required', 'integer', 'min:1'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'string', 'max:255', new EmailAddress],
            'phone' => ['required', 'string', new GenericPhone],
            'notes' => ['nullable', 'string', 'max:2000'],
            'consent' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'space.required' => 'Choose a hub space.',
            'plan.required' => 'Choose a booking plan.',
            'plan.Illuminate\Validation\Rules\Enum' => 'Choose a valid booking plan (hourly, daily, monthly, or annual).',
            'units.required' => 'Enter the booking duration.',
            'units.integer' => 'Enter a whole number for duration.',
            'units.min' => 'Duration must be at least 1.',
            'guests.required' => 'Enter the number of guests.',
            'guests.integer' => 'Enter a whole number for guests.',
            'guests.min' => 'At least 1 guest is required.',
            'start_date.required' => 'Choose a start date.',
            'start_date.date_format' => 'Enter a valid start date in YYYY-MM-DD format.',
            'start_time.required' => 'Choose a start time.',
            'start_time.date_format' => 'Enter a valid start time in HH:MM format.',
            'name.required' => 'Enter your name.',
            'name.min' => 'Enter your name.',
            'email.required' => 'Enter an email address like name@example.com.',
            'phone.required' => 'Enter a valid phone number with at least 8 digits.',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['space', 'plan', 'units', 'guests', 'start_date', 'start_time'])) {
                    return;
                }

                try {
                    app(CalculateHubBooking::class)->handle([
                        'space' => $this->input('space'),
                        'plan' => $this->input('plan'),
                        'units' => $this->input('units'),
                        'guests' => $this->input('guests'),
                        'start_date' => $this->input('start_date'),
                        'start_time' => $this->input('start_time'),
                    ]);
                } catch (ValidationException $e) {
                    foreach ($e->errors() as $field => $messages) {
                        foreach ($messages as $message) {
                            $validator->errors()->add($field, $message);
                        }
                    }
                }
            },
        ];
    }
}
