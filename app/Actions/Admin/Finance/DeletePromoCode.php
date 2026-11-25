<?php

declare(strict_types=1);

namespace App\Actions\Admin\Finance;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Deletes a campaign code that was never used. Used codes are part of financial history: switch them off instead.
 */
final class DeletePromoCode
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    public function handle(User $actor, PromoCode $promoCode): void
    {
        DB::transaction(function () use ($actor, $promoCode): void {
            $code = PromoCode::query()->whereKey($promoCode->id)->lockForUpdate()->firstOrFail();

            if ($code->isScholarship()) {
                throw new ConflictHttpException('Scholarship codes cannot be deleted. Switch one off to revoke it.');
            }

            if ($code->redemptions_count > 0 || $code->redemptions()->exists() || $code->payments()->withTrashed()->exists()) {
                throw new ConflictHttpException('This code has been used. Switch it off instead of deleting it.');
            }

            $code->delete();

            $this->audit->record(
                actor: $actor,
                action: 'promo.deleted',
                target: $code,
                metadata: ['code' => $code->code],
                text: "Deleted discount code {$code->code}",
            );
        });
    }
}
