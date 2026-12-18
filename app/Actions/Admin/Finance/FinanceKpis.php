<?php

declare(strict_types=1);

namespace App\Actions\Admin\Finance;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ScholarshipDecision;
use App\Models\Payment;
use App\Models\ScholarshipApplicationDetail;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Finance headline figures, always computed from payment records. Amounts are integer kobo.
 * `from` / `to` narrow the money received; the queues are always "right now".
 */
final class FinanceKpis
{
    /**
     * @return array{
     *     revenue_collected_kobo: int,
     *     revenue_this_month_kobo: int,
     *     discounts_given_kobo: int,
     *     scholarship_awarded_kobo: int,
     *     transfers_to_confirm: array{count: int, amount_kobo: int},
     *     awaiting_payment: array{count: int, amount_kobo: int},
     *     failed_count: int,
     *     by_method: list<array{method: string, count: int, amount_kobo: int}>
     * }
     */
    public function handle(?string $from = null, ?string $to = null): array
    {
        $paid = function () use ($from, $to): Builder {
            return Payment::query()
                ->where('status', PaymentStatus::Paid->value)
                ->when($from, fn (Builder $q) => $q->where('paid_at', '>=', CarbonImmutable::parse((string) $from, 'UTC')->startOfDay()))
                ->when($to, fn (Builder $q) => $q->where('paid_at', '<=', CarbonImmutable::parse((string) $to, 'UTC')->endOfDay()));
        };

        $monthStart = CarbonImmutable::now((string) config('tfn.display_timezone', 'Africa/Lagos'))->startOfMonth()->utc();

        $byMethod = $paid()->toBase()
            ->selectRaw('method, count(*) as total, sum(amount_due_kobo) as amount')
            ->groupBy('method')
            ->get()
            ->keyBy('method');

        return [
            'revenue_collected_kobo' => (int) $paid()->sum('amount_due_kobo'),
            'revenue_this_month_kobo' => (int) Payment::query()
                ->where('status', PaymentStatus::Paid->value)
                ->where('paid_at', '>=', $monthStart)
                ->sum('amount_due_kobo'),
            'discounts_given_kobo' => (int) $paid()->where('method', '!=', PaymentMethod::ScholarshipFull->value)->sum('discount_kobo'),
            'scholarship_awarded_kobo' => (int) ScholarshipApplicationDetail::query()
                ->where('decision', ScholarshipDecision::Awarded->value)
                ->sum('awarded_value_kobo'),
            'transfers_to_confirm' => $this->queue(PaymentStatus::AwaitingVerification, PaymentMethod::Transfer),
            'awaiting_payment' => $this->queue(PaymentStatus::Pending),
            'failed_count' => Payment::query()->where('status', PaymentStatus::Failed->value)->count(),
            'by_method' => array_map(static fn (PaymentMethod $method): array => [
                'method' => $method->value,
                'count' => (int) ($byMethod->get($method->value)->total ?? 0),
                'amount_kobo' => (int) ($byMethod->get($method->value)->amount ?? 0),
            ], PaymentMethod::cases()),
        ];
    }

    /**
     * @return array{count: int, amount_kobo: int}
     */
    private function queue(PaymentStatus $status, ?PaymentMethod $method = null): array
    {
        $query = Payment::query()
            ->where('status', $status->value)
            ->when($method, static fn (Builder $q) => $q->where('method', $method?->value));

        return [
            'count' => (clone $query)->count(),
            'amount_kobo' => (int) $query->sum('amount_due_kobo'),
        ];
    }
}
