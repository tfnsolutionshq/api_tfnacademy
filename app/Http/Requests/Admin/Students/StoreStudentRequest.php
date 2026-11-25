<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Students;

use App\Rules\EmailAddress;
use App\Rules\GenericPhone;
use Illuminate\Foundation\Http\FormRequest;

class StoreStudentRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            // An existing email is answered by the controller with 409 and the student's id.
            'email' => ['required', 'string', 'max:255', new EmailAddress],
            'phone' => ['nullable', 'string', 'max:20', new GenericPhone],
        ];
    }
}
