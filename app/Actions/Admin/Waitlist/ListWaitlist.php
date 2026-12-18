<?php

declare(strict_types=1);

namespace App\Actions\Admin\Waitlist;

use App\Models\WaitlistEntry;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ListWaitlist
{
    /**
     * @return Builder<WaitlistEntry>
     */
    public function query(): Builder
    {
        return WaitlistEntry::query()->with('programme');
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['name', 'email', 'phone'],
            filters: [
                'programme_id' => Filter::exact('programme_id'),
                'state' => Filter::exact('state'),
                'environment' => Filter::exact('environment'),
                'joined_from' => Filter::from('created_at'),
                'joined_to' => Filter::to('created_at'),
            ],
            sorts: ['name' => 'name', 'created_at' => 'created_at'],
        );
    }
}
