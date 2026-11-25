<?php

declare(strict_types=1);

use App\Models\PromoCode;
use Illuminate\Database\Migrations\Migration;

/**
 * Stage 3 stored scholarship codes as inactive. From Stage 4 `is_active = false` means "revoked by finance",
 * and ownership is enforced in code, so previously awarded codes are switched on.
 */
return new class extends Migration
{
    public function up(): void
    {
        PromoCode::query()->where('kind', 'scholarship')->where('is_active', false)->get()
            ->each(static fn (PromoCode $code) => $code->update(['is_active' => true]));
    }

    public function down(): void
    {
        PromoCode::query()->where('kind', 'scholarship')->where('is_active', true)->get()
            ->each(static fn (PromoCode $code) => $code->update(['is_active' => false]));
    }
};
