<?php

declare(strict_types=1);

namespace App\Http\Resources\Talent;

use App\Models\TalentProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TalentProfile
 */
class MyTalentConsentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'role_title' => $this->role_title,
            'consent' => $this->consent_given_at !== null,
            'consent_given_at' => $this->consent_given_at?->toIso8601String(),
            'is_published' => $this->is_published,
        ];
    }
}
