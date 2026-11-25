<?php

declare(strict_types=1);

namespace App\Actions\Admin\Finance;

use App\Models\Payment;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ListPayments
{
    /**
     * @return Builder<Payment>
     */
    public function query(): Builder
    {
        return Payment::query()->with([
            'application.programme', 'application.cohort', 'promoCode', 'confirmedBy', 'collectedBy',
        ]);
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: [
                'reference',
                'narration',
                static function (Builder $query, string $term): void {
                    $query->whereHas('application', static function (Builder $application) use ($term): void {
                        $application->where(static fn (Builder $inner) => $inner
                            ->where('name', 'like', "%{$term}%")
                            ->orWhere('email', 'like', "%{$term}%")
                            ->orWhere('reference', 'like', "%{$term}%"));
                    });
                },
            ],
            filters: [
                'status' => Filter::in('status'),
                'method' => Filter::in('method'),
                'promo_code_id' => Filter::exact('promo_code_id'),
                'application_id' => Filter::exact('application_id'),
                'programme_id' => Filter::custom(
                    static fn (Builder $query, mixed $value): Builder => $query->whereHas(
                        'application',
                        static fn (Builder $application) => $application->where('programme_id', (string) $value),
                    ),
                ),
                'cohort_id' => Filter::custom(
                    static fn (Builder $query, mixed $value): Builder => $query->whereHas(
                        'application',
                        static fn (Builder $application) => $application->where('cohort_id', (string) $value),
                    ),
                ),
                'from' => Filter::from('created_at'),
                'to' => Filter::to('created_at'),
                'paid_from' => Filter::from('paid_at'),
                'paid_to' => Filter::to('paid_at'),
            ],
            sorts: [
                'created_at' => 'created_at',
                'paid_at' => 'paid_at',
                'amount' => 'amount_due_kobo',
                'reference' => 'reference',
                'status' => 'status',
            ],
            defaultSort: '-created_at',
        );
    }
}
