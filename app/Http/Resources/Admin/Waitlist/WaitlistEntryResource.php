<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Waitlist;

use App\Models\WaitlistEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WaitlistEntry
 */
class WaitlistEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'programme' => $this->programme === null ? null : [
                'id' => $this->programme->id,
                'name' => $this->programme->name,
                'slug' => $this->programme->slug,
            ],
            'starting_point' => $this->starting_point->value,
            'name' => $this->name,
            'gender' => $this->gender,
            'dob' => $this->dob->toDateString(),
            'guardian_name' => $this->guardian_name,
            'guardian_phone' => $this->guardian_phone,
            'email' => $this->email,
            'phone' => $this->phone,
            'whatsapp' => $this->whatsapp,
            'state' => $this->state,
            'heard_about' => $this->heard_about,
            'environment' => $this->environment->value,
            'joined_at' => $this->created_at->toIso8601String(),
        ];
    }
}
