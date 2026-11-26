<?php

declare(strict_types=1);

namespace App\Actions\Admin\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * An optional `from` / `to` range of calendar days in the display timezone (Africa/Lagos).
 */
final readonly class ReportPeriod
{
    public function __construct(
        public ?CarbonImmutable $from = null,
        public ?CarbonImmutable $to = null,
    ) {}

    public static function timezone(): string
    {
        return (string) config('tfn.display_timezone', 'Africa/Lagos');
    }

    public static function fromDates(?string $from, ?string $to): self
    {
        return new self(
            $from !== null ? CarbonImmutable::parse($from, self::timezone())->startOfDay() : null,
            $to !== null ? CarbonImmutable::parse($to, self::timezone())->endOfDay() : null,
        );
    }

    /**
     * Narrows a timestamp column stored in UTC.
     *
     * @param  Builder<*>  $query
     */
    public function apply(Builder $query, string $column): void
    {
        if ($this->from !== null) {
            $query->where($column, '>=', $this->from->utc());
        }

        if ($this->to !== null) {
            $query->where($column, '<=', $this->to->utc());
        }
    }

    /**
     * @return array{from: string|null, to: string|null}
     */
    public function toArray(): array
    {
        return ['from' => $this->from?->toDateString(), 'to' => $this->to?->toDateString()];
    }
}
