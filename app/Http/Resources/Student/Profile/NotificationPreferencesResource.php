<?php

declare(strict_types=1);

namespace App\Http\Resources\Student\Profile;

use App\Models\StudentProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StudentProfile
 */
class NotificationPreferencesResource extends JsonResource
{
    /**
     * @return array<string, bool>
     */
    public function toArray(Request $request): array
    {
        return [
            'email' => $this->notify_email,
            'whatsapp' => $this->notify_whatsapp,
            'in_app' => $this->notify_in_app,
        ];
    }
}
