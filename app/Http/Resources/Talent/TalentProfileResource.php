<?php

declare(strict_types=1);

namespace App\Http\Resources\Talent;

use App\Models\TalentProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public-safe talent profile projection. Never exposes internal paths or private fields.
 *
 * @mixin TalentProfile
 */
class TalentProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'role_title' => $this->role_title,
            'skills' => $this->skills,
            'availability' => $this->availability->value,
            'bio' => $this->bio,
            'signature_project' => $this->signature_project,
            'photo_url' => $this->photoUrl(),
            'programme' => $this->programme !== null ? [
                'slug' => $this->programme->slug,
                'short_name' => $this->programme->short_name,
                'name' => $this->programme->name,
            ] : null,
        ];
    }
}
