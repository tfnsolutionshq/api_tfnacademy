<?php

declare(strict_types=1);

namespace App\Actions\Admin\Facilitators;

use App\Models\User;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every account holding the facilitator role (`instructor`), active or not.
 */
final class ListFacilitators
{
    public const RELATIONS = ['facilitations.cohort'];

    /**
     * @return Builder<User>
     */
    public function query(): Builder
    {
        return User::query()->facilitators()->with(self::RELATIONS);
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['name', 'email', 'phone'],
            filters: [
                'cohort_id' => Filter::custom(
                    static fn (Builder $query, mixed $value): Builder => $query->whereHas(
                        'facilitations',
                        static fn (Builder $facilitations): Builder => $facilitations->where('cohort_id', (string) $value),
                    ),
                    ['uuid'],
                ),
                'is_active' => Filter::boolean('is_active'),
            ],
            sorts: ['name' => 'name', 'email' => 'email', 'created_at' => 'created_at'],
            defaultSort: 'name',
        );
    }
}
