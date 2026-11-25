<?php

declare(strict_types=1);

namespace App\Actions\Admin\Finance;

use App\Models\PromoCode;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ListPromoCodes
{
    /**
     * @return Builder<PromoCode>
     */
    public function query(): Builder
    {
        return PromoCode::query();
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['code', 'label', 'bound_email'],
            filters: [
                'kind' => Filter::exact('kind'),
                'type' => Filter::exact('type'),
                'is_active' => Filter::boolean('is_active'),
            ],
            sorts: [
                'created_at' => 'created_at',
                'code' => 'code',
                'expires_at' => 'expires_at',
                'redemptions_count' => 'redemptions_count',
            ],
            defaultSort: '-created_at',
        );
    }
}
