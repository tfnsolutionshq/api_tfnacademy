<?php

declare(strict_types=1);

namespace App\Http\Requests\Applicant\Payments;

use App\Http\Requests\Applications\LookupApplicationStatusRequest;
use Illuminate\Validation\Rule;

/** Online and transfer stay on the existing public endpoint; this one only declares cash. */
class DeclareCashRequest extends LookupApplicationStatusRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'method' => ['required', 'string', Rule::in(['cash'])]];
    }
}
