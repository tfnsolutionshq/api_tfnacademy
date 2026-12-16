<?php

declare(strict_types=1);

namespace App\Actions\Admin\Settings;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\SettingType;
use App\Models\Setting;
use App\Models\User;
use App\Support\HomeCache;
use App\Support\Money;
use App\Support\ProgrammeCache;
use Illuminate\Support\Facades\DB;

/**
 * The fee charged when neither the cohort nor the programme has its own price.
 */
final class UpdateStandardFee
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    public function handle(User $actor, int $kobo): void
    {
        DB::transaction(function () use ($actor, $kobo): void {
            $before = Setting::courseFeeKobo();

            if ($before === $kobo) {
                return;
            }

            $setting = Setting::query()->firstOrNew(['key' => 'course_fee_kobo'], [
                'is_public' => true,
                'description' => 'Standard course fee in kobo',
            ]);
            $setting->fill(['value' => (string) $kobo, 'type' => SettingType::Integer])->save();

            $this->audit->record(
                actor: $actor,
                action: 'settings.standard_fee_updated',
                target: $setting,
                metadata: ['from_kobo' => $before, 'to_kobo' => $kobo],
                text: 'Changed the standard fee to NGN '.Money::fromKobo($kobo, 'NGN')->nairaString(),
            );
        });

        // Public programme and home payloads cache the fee.
        ProgrammeCache::flush();
        HomeCache::flush();
    }
}
