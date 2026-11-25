<?php

declare(strict_types=1);

namespace App\Actions\Admin\Staff;

use App\Models\User;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

/**
 * Query + list definition for GET /admin/staff. "Staff" = users holding at least one role other than `student`.
 */
final class ListStaff
{
    /**
     * @return Builder<User>
     */
    public function query(): Builder
    {
        return User::query()->staff()->with('roles');
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['name', 'email', 'phone'],
            filters: [
                'role' => Filter::custom(
                    static fn (Builder $query, mixed $value): Builder => $query->whereHas(
                        'roles',
                        static fn (Builder $roles): Builder => $roles->where('name', (string) $value),
                    ),
                    ['string', 'max:100'],
                ),
                'is_active' => Filter::boolean('is_active'),
            ],
            sorts: [
                'name' => 'name',
                'email' => 'email',
                'created_at' => 'created_at',
                'last_login_at' => 'last_login_at',
            ],
            defaultSort: 'name',
        );
    }
}
