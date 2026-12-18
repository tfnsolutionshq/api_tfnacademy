<?php

declare(strict_types=1);

namespace App\Http\Resources\Applicant\Waitlist;

use App\Models\Programme;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Deliberately carries nothing about the stored entry, so a first and a repeat submission look the same.
 *
 * @mixin Programme
 */
class WaitlistJoinedResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'message' => 'You are on the waitlist.',
            'programme' => ['name' => $this->name, 'slug' => $this->slug],
        ];
    }
}
