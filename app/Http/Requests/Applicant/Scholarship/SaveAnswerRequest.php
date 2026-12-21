<?php

declare(strict_types=1);

namespace App\Http\Requests\Applicant\Scholarship;

use App\Http\Requests\Applications\LookupApplicationStatusRequest;

/** Proof of ownership (email or token) plus the chosen option position. */
class SaveAnswerRequest extends LookupApplicationStatusRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'option' => ['required', 'integer:strict', 'min:0', 'max:5']];
    }
}
