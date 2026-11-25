<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Sessions;

use Illuminate\Foundation\Http\FormRequest;

class RecordAttendanceRequest extends FormRequest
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
            'attendance' => ['required', 'array', 'min:1', 'max:500'],
            'attendance.*.enrolment_id' => ['required', 'uuid', 'distinct'],
            'attendance.*.present' => ['required', 'boolean'],
        ];
    }
}
