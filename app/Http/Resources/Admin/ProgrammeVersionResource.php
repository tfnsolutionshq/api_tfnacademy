<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\ProgrammeVersion;
use Illuminate\Http\Request;

/**
 * @mixin ProgrammeVersion
 */
class ProgrammeVersionResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'version' => $this->version,
            'content' => $this->snapshot,
            'published_by' => $this->published_by,
            'created_at' => $this->iso($this->created_at),
        ];
    }
}
