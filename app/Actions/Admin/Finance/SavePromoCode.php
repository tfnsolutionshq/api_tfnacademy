<?php

declare(strict_types=1);

namespace App\Actions\Admin\Finance;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Creates or edits a campaign discount code. Scholarship codes come only from awards and are never edited.
 * Edits do not change past payments: each one keeps its own snapshot.
 */
final class SavePromoCode
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(User $actor, array $attributes): PromoCode
    {
        return DB::transaction(function () use ($actor, $attributes): PromoCode {
            $code = PromoCode::query()->create([
                'is_active' => true,
                ...$attributes,
                'kind' => PromoCode::KIND_CAMPAIGN,
                'redemptions_count' => 0,
            ]);

            $this->audit->record(
                actor: $actor,
                action: 'promo.created',
                target: $code,
                metadata: ['code' => $code->code, 'type' => $code->type->value, 'value' => $code->value],
                text: "Created discount code {$code->code}",
            );

            return $code->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(User $actor, PromoCode $promoCode, array $attributes): PromoCode
    {
        return DB::transaction(function () use ($actor, $promoCode, $attributes): PromoCode {
            $code = PromoCode::query()->whereKey($promoCode->id)->lockForUpdate()->firstOrFail();

            if ($code->isScholarship()) {
                throw new ConflictHttpException('Scholarship codes cannot be edited. Switch one off to revoke it.');
            }

            $code->fill($attributes);

            if ($code->max_redemptions !== null && $code->max_redemptions < $code->redemptions_count) {
                throw ValidationException::withMessages([
                    'usage_limit' => ["This code has already been used {$code->redemptions_count} times."],
                ]);
            }

            if ($code->starts_at !== null && $code->expires_at !== null && $code->expires_at->lte($code->starts_at)) {
                throw ValidationException::withMessages(['expires_at' => ['The expiry must be after the start.']]);
            }

            $changed = array_keys($code->getDirty());
            $code->save();

            $this->audit->record(
                actor: $actor,
                action: 'promo.updated',
                target: $code,
                metadata: ['code' => $code->code, 'changed' => $changed],
                text: "Updated discount code {$code->code}",
            );

            return $code->refresh();
        });
    }
}
