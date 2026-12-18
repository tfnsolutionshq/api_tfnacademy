<?php

declare(strict_types=1);

namespace App\Http\Requests\Applicant\Applications;

use App\Http\Requests\Applications\LookupApplicationStatusRequest;

/** Proof of ownership (email or token) plus the change being asked for. */
class ChooseCohortRequest extends LookupApplicationStatusRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'cohort_id' => ['required', 'string', 'uuid']];
    }
}
