<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Finance;

use App\Enums\PromoCodeType;
use App\Http\Resources\Admin\AdminResource;
use App\Models\PromoCode;
use Illuminate\Http\Request;

/**
 * @mixin PromoCode
 */
class PromoCodeResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isFlat = $this->type === PromoCodeType::Flat;

        return [
            'id' => $this->id,
            'code' => $this->code,
            'kind' => $this->kind,
            'type' => $this->type->value,
            'percent' => $isFlat ? null : $this->value,
            'amount_kobo' => null,
            'amount' => null,
            ...($isFlat ? $this->money('amount', $this->value) : []),
            'label' => $this->label,
            'usage_limit' => $this->max_redemptions,
            'used' => $this->redemptions_count,
            'starts_at' => $this->iso($this->starts_at),
            'expires_at' => $this->iso($this->expires_at),
            'is_active' => $this->is_active,
            'status' => $this->derivedStatus(),
            'bound_email' => $this->bound_email,
            'application_id' => $this->application_id,
            'created_at' => $this->iso($this->created_at),
        ];
    }

    private function derivedStatus(): string
    {
        return match (true) {
            ! $this->is_active => 'inactive',
            $this->expires_at !== null && $this->expires_at->isPast() => 'expired',
            $this->max_redemptions !== null && $this->redemptions_count >= $this->max_redemptions => 'used_up',
            $this->starts_at !== null && $this->starts_at->isFuture() => 'scheduled',
            default => 'active',
        };
    }
}
