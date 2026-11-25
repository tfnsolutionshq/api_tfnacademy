<?php

declare(strict_types=1);

namespace App\Actions\Admin\Finance;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Switches a code on or off. Off revokes a scholarship code's discount for future payments.
 */
final class TogglePromoCode
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    public function handle(User $actor, PromoCode $promoCode, bool $active): PromoCode
    {
        return DB::transaction(function () use ($actor, $promoCode, $active): PromoCode {
            $code = PromoCode::query()->whereKey($promoCode->id)->lockForUpdate()->firstOrFail();

            if ($code->is_active === $active) {
                return $code;
            }

            $code->update(['is_active' => $active]);

            $this->audit->record(
                actor: $actor,
                action: 'promo.toggled',
                target: $code,
                metadata: ['code' => $code->code, 'is_active' => $active],
                text: ($active ? 'Switched on' : 'Switched off')." discount code {$code->code}",
            );

            return $code;
        });
    }
}
