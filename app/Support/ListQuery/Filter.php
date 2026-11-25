<?php

declare(strict_types=1);

namespace App\Support\ListQuery;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * One whitelisted `?filter[name]=` entry of an admin list: validation rules plus how it narrows the query.
 */
final class Filter
{
    /**
     * Query strings carry booleans as text, so accept true/false as well as 1/0.
     */
    public const BOOLEAN_RULES = ['in:true,false,1,0'];

    /**
     * @param  list<mixed>  $rules  validation rules for the filter value
     * @param  Closure(Builder<*>, mixed): mixed  $apply
     */
    private function __construct(
        private readonly array $rules,
        private readonly Closure $apply,
    ) {}

    public static function exact(string $column): self
    {
        return new self(
            ['string', 'max:191'],
            static fn (Builder $query, mixed $value): Builder => $query->where($query->qualifyColumn($column), (string) $value),
        );
    }

    /**
     * Comma-separated list matched with IN (e.g. filter[status]=new,resolved).
     */
    public static function in(string $column): self
    {
        return new self(
            ['string', 'max:500'],
            static function (Builder $query, mixed $value) use ($column): Builder {
                $values = array_values(array_filter(
                    array_map('trim', explode(',', (string) $value)),
                    static fn (string $v): bool => $v !== '',
                ));

                return $query->whereIn($query->qualifyColumn($column), $values);
            },
        );
    }

    public static function boolean(string $column): self
    {
        return new self(
            self::BOOLEAN_RULES,
            static fn (Builder $query, mixed $value): Builder => $query->where(
                $query->qualifyColumn($column),
                filter_var($value, FILTER_VALIDATE_BOOLEAN),
            ),
        );
    }

    public static function from(string $column): self
    {
        return new self(
            ['date'],
            static fn (Builder $query, mixed $value): Builder => $query->where(
                $query->qualifyColumn($column),
                '>=',
                CarbonImmutable::parse((string) $value, 'UTC')->startOfDay(),
            ),
        );
    }

    public static function to(string $column): self
    {
        return new self(
            ['date'],
            static fn (Builder $query, mixed $value): Builder => $query->where(
                $query->qualifyColumn($column),
                '<=',
                CarbonImmutable::parse((string) $value, 'UTC')->endOfDay(),
            ),
        );
    }

    /**
     * @param  Closure(Builder<*>, mixed): mixed  $apply
     * @param  list<mixed>  $rules
     */
    public static function custom(Closure $apply, array $rules = ['string', 'max:191']): self
    {
        return new self($rules, $apply);
    }

    /**
     * @return list<mixed>
     */
    public function rules(): array
    {
        return ['nullable', ...$this->rules];
    }

    /**
     * @param  Builder<*>  $query
     */
    public function apply(Builder $query, mixed $value): void
    {
        ($this->apply)($query, $value);
    }
}
