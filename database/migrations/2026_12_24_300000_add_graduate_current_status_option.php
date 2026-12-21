<?php

declare(strict_types=1);

use App\Enums\LookupGroup;
use App\Models\LookupOption;
use Illuminate\Database\Migrations\Migration;

/**
 * Adds "Graduate" to the current-status options. Additive and idempotent; the existing options keep their order.
 */
return new class extends Migration
{
    public function up(): void
    {
        LookupOption::query()->firstOrCreate(
            ['group' => LookupGroup::CurrentStatuses->value, 'code' => 'graduate'],
            [
                'label' => 'Graduate',
                'is_enabled' => true,
                'metadata' => null,
                'sort_order' => ((int) LookupOption::query()->where('group', LookupGroup::CurrentStatuses->value)->max('sort_order')) + 1,
            ],
        );
    }

    public function down(): void
    {
        // Only removes the option when nothing refers to it by label would be unsafe to check here, so it is
        // disabled rather than deleted: past applications keep their stored text.
        LookupOption::query()
            ->where('group', LookupGroup::CurrentStatuses->value)
            ->where('code', 'graduate')
            ->update(['is_enabled' => false]);
    }
};
