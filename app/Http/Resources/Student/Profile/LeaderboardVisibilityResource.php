<?php

declare(strict_types=1);

namespace App\Http\Resources\Student\Profile;

use App\Models\StudentProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StudentProfile
 */
class LeaderboardVisibilityResource extends JsonResource
{
    /**
     * @return array<string, bool>
     */
    public function toArray(Request $request): array
    {
        return ['visible' => $this->leaderboard_visible];
    }
}
