<?php

declare(strict_types=1);

namespace App\Actions\Student\Shared;

use App\Models\Payment;
use App\Models\User;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ListOwnPayments
{
    public function __construct(private readonly OwnRecords $own) {}

    /**
     * @return Builder<Payment>
     */
    public function query(User $student): Builder
    {
        return $this->own->payments($student)->with(['application', 'promoCode']);
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['reference'],
            filters: ['status' => Filter::in('status'), 'method' => Filter::in('method')],
            sorts: ['created_at' => 'created_at', 'amount' => 'amount_due_kobo'],
        );
    }
}
