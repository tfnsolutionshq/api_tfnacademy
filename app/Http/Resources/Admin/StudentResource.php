<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\Enrolment;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * @mixin User
 */
class StudentResource extends AdminResource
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
            'status' => $this->studentStatus()->value,
            // Different dates of birth under one email suggest two people share it.
            'needs_identity_review' => $this->enrolments
                ->map(static fn (Enrolment $e): ?string => $e->application?->dob?->toDateString())
                ->filter()
                ->unique()
                ->count() > 1,
            'enrolments' => $this->enrolments->sortByDesc('created_at')->values()->map(fn (Enrolment $e): array => [
                'id' => $e->id,
                'status' => $e->status->value,
                'application_id' => $e->application_id,
                'reference' => $e->application?->reference,
                'programme' => ['id' => $e->programme_id, 'name' => $e->programme?->name],
                'cohort' => $e->cohort !== null ? ['id' => $e->cohort->id, 'name' => $e->cohort->name] : null,
                'activated_at' => $this->iso($e->activated_at),
                'created_at' => $this->iso($e->created_at),
            ])->all(),
            'last_login_at' => $this->iso($this->last_login_at),
            'created_at' => $this->iso($this->created_at),
        ];
    }
}
