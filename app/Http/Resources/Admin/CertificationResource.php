<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\Certification;
use Illuminate\Http\Request;

/**
 * @mixin Certification
 */
class CertificationResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'programmes_count' => $this->whenCounted('programmes'),
        ];
    }
}
