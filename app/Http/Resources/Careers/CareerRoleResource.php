<?php

declare(strict_types=1);

namespace App\Http\Resources\Careers;

use App\Models\CareerRole;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CareerRole
 */
class CareerRoleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'title' => $this->title,
            'department' => $this->department,
            'employment_type' => $this->employment_type,
            'location' => $this->location,
            'summary' => $this->summary,
            'responsibilities' => $this->responsibilities,
            'requirements' => $this->requirements,
            'status' => $this->status->value,
            'sort_order' => $this->sort_order,
        ];
    }
}
