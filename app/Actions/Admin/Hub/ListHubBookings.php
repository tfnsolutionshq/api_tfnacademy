<?php

declare(strict_types=1);

namespace App\Actions\Admin\Hub;

use App\Models\HubBooking;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ListHubBookings
{
    /**
     * @return Builder<HubBooking>
     */
    public function query(): Builder
    {
        return HubBooking::query()->with('space');
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['reference', 'name', 'email', 'phone'],
            filters: [
                'space_id' => Filter::exact('space_id'),
                'status' => Filter::in('status'),
                'plan' => Filter::in('plan'),
                // Bookings that touch the range.
                'date_from' => Filter::custom(
                    static fn (Builder $query, mixed $value): Builder => $query->whereDate('end_date', '>=', (string) $value),
                    ['date_format:Y-m-d'],
                ),
                'date_to' => Filter::custom(
                    static fn (Builder $query, mixed $value): Builder => $query->whereDate('start_date', '<=', (string) $value),
                    ['date_format:Y-m-d'],
                ),
            ],
            sorts: ['start_date' => 'start_date', 'created_at' => 'created_at', 'total' => 'total_kobo'],
            defaultSort: '-created_at',
        );
    }
}
