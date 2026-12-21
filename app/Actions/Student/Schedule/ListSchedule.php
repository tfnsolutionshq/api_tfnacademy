<?php

declare(strict_types=1);

namespace App\Actions\Student\Schedule;

use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The learner's schedule as a shared-mechanism list: sessions still to finish (upcoming, earliest first) or already ended
 * (past, newest first). Filters: cohort, mode, and a from/to date range read as days in the academy timezone, so
 * `filter[from]=2026-01-10` means Lagos midnight, not UTC midnight.
 */
final class ListSchedule
{
    public function __construct(private readonly OwnSchedule $own) {}

    /**
     * @param  Collection<string, Enrolment>  $enrolments
     * @return Builder<ClassSession>
     */
    public function query(Collection $enrolments, string $when): Builder
    {
        $query = $this->own->sessions($enrolments);

        return $when === 'upcoming'
            ? $query->where('ends_at', '>', now())
            : $query->where('ends_at', '<=', now());
    }

    public function definition(string $when): ListDefinition
    {
        $zone = (string) config('tfn.display_timezone', 'Africa/Lagos');

        return new ListDefinition(
            search: ['title', 'location'],
            filters: [
                'cohort_id' => Filter::custom(static fn (Builder $query, mixed $value): Builder => $query->where('cohort_id', (string) $value), ['uuid']),
                'mode' => Filter::custom(static fn (Builder $query, mixed $value): Builder => $query->where('mode', (string) $value), ['string', 'in:in_person,online']),
                'from' => Filter::custom(
                    static fn (Builder $query, mixed $value): Builder => $query->where('starts_at', '>=', CarbonImmutable::createFromFormat('Y-m-d', (string) $value, $zone)->startOfDay()->utc()),
                    ['date_format:Y-m-d'],
                ),
                'to' => Filter::custom(
                    static fn (Builder $query, mixed $value): Builder => $query->where('starts_at', '<=', CarbonImmutable::createFromFormat('Y-m-d', (string) $value, $zone)->endOfDay()->utc()),
                    ['date_format:Y-m-d'],
                ),
            ],
            sorts: ['starts_at' => 'starts_at'],
            defaultSort: $when === 'upcoming' ? 'starts_at' : '-starts_at',
        );
    }
}
