<?php

declare(strict_types=1);

namespace App\Http\Resources\Certificates;

use App\Models\Certificate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Minimal public certificate verification response (AGENTS.md section 8.6).
 *
 * @mixin Certificate
 */
class CertificateVerificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'number' => $this->number,
            'holder_name' => $this->holder_name,
            'programme' => $this->programme?->name,
            'level' => $this->level,
            'issued_at' => $this->issued_at->toIso8601String(),
            'status' => $this->status->value,
        ];
    }
}
