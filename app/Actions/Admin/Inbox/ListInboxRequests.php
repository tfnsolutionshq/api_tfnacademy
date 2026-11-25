<?php

declare(strict_types=1);

namespace App\Actions\Admin\Inbox;

use App\Enums\InboxType;
use App\Models\InboxRequest;
use App\Models\User;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ListInboxRequests
{
    /**
     * Only the types the user may view.
     *
     * @return Builder<InboxRequest>
     */
    public function query(User $user): Builder
    {
        $types = array_values(array_filter(
            InboxType::cases(),
            static fn (InboxType $type): bool => $user->can($type->viewAnyPermission()),
        ));

        return InboxRequest::query()
            ->with('owner')
            ->whereIn('type', array_map(static fn (InboxType $type): string => $type->value, $types));
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['reference', 'name', 'email', 'phone', 'subject'],
            filters: [
                'type' => Filter::in('type'),
                'status' => Filter::in('status'),
                // `none` lists requests nobody has picked up.
                'owner_id' => Filter::custom(
                    static fn (Builder $query, mixed $value): Builder => (string) $value === 'none'
                        ? $query->whereNull('owner_id')
                        : $query->where('owner_id', (string) $value),
                ),
                'from' => Filter::from('created_at'),
                'to' => Filter::to('created_at'),
            ],
            sorts: [
                'created_at' => 'created_at',
                'updated_at' => 'updated_at',
                'name' => 'name',
                'status' => 'status',
            ],
            defaultSort: '-created_at',
        );
    }
}
