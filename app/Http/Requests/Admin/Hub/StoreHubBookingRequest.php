<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Hub;

use App\Enums\HubPlan;
use App\Rules\EmailAddress;
use App\Rules\GenericPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Shape only: duration, capacity, dates and hours are checked by the shared booking calculation.
 * Any price sent by the client is ignored.
 */
class StoreHubBookingRequest extends FormRequest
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
            'space' => ['required', 'string', Rule::exists('hub_spaces', 'slug')->where('is_active', true)->whereNull('deleted_at')],
            'plan' => ['required', Rule::enum(HubPlan::class)],
            'units' => ['required', 'integer', 'min:1'],
            'guests' => ['required', 'integer', 'min:1'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'string', 'max:255', new EmailAddress],
            'phone' => ['required', 'string', 'max:30', new GenericPhone],
            'notes' => ['nullable', 'string', 'max:2000'],
            'status' => ['nullable', Rule::in(['requested', 'confirmed'])],
        ];
    }
}
