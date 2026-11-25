<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\CohortFacilitator;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * @mixin User
 */
class FacilitatorResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'is_active' => $this->is_active,
            'must_change_password' => $this->must_change_password,
            'cohorts' => $this->facilitations->map(static fn (CohortFacilitator $f): array => [
                'id' => $f->cohort_id,
                'name' => $f->cohort?->name,
                'role' => $f->role->value,
            ])->values()->all(),
            'last_login_at' => $this->iso($this->last_login_at),
            'created_at' => $this->iso($this->created_at),
        ];
    }
}
