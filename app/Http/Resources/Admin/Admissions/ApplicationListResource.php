<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Admissions;

use App\Http\Resources\Admin\AdminResource;
use App\Models\Application;
use Illuminate\Http\Request;

/**
 * @mixin Application
 */
class ApplicationListResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $latestPayment = $this->payments->sortByDesc('created_at')->first();

        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'gender' => $this->gender,
            'programme_id' => $this->programme_id,
            'programme_name' => $this->programme?->name,
            'cohort_id' => $this->cohort_id,
            'cohort_name' => $this->cohort?->name,
            'scholarship_id' => $this->scholarship_id,
            'scholarship_name' => $this->scholarship?->name,
            'submitted_at' => $this->iso($this->submitted_at),
            'payment_method' => $latestPayment?->method->value,
            'payment_status' => $latestPayment?->status->value,
            'payment_expires_at' => $this->iso($latestPayment?->expires_at),
            'created_at' => $this->iso($this->created_at),
        ];
    }
}
