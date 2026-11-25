<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\ClassSession;
use App\Models\SessionAttendance;
use Illuminate\Http\Request;

/**
 * @mixin ClassSession
 */
class SessionResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'cohort_id' => $this->cohort_id,
            'title' => $this->title,
            'starts_at' => $this->iso($this->starts_at),
            'ends_at' => $this->iso($this->ends_at),
            'mode' => $this->mode->value,
            'location' => $this->location,
            'link' => $this->link,
            'attendance' => $this->whenLoaded('attendances', fn () => $this->attendances->map(
                static fn (SessionAttendance $a): array => ['enrolment_id' => $a->enrolment_id, 'present' => $a->present],
            )->values()->all()),
        ];
    }
}
