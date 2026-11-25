<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\Enrolment;
use Illuminate\Http\Request;

/**
 * @mixin Enrolment
 */
class CohortMemberResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $application = $this->application;

        return [
            'enrolment_id' => $this->id,
            'application_id' => $this->application_id,
            'reference' => $application?->reference,
            'name' => $application?->name,
            'email' => $application?->email,
            'phone' => $application?->phone,
            'status' => $this->status->value,
            'cohort_id' => $this->cohort_id,
            'activated_at' => $this->iso($this->activated_at),
            'created_at' => $this->iso($this->created_at),
        ];
    }
}
