<?php

declare(strict_types=1);

namespace App\Support\ListQuery;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The single shared mechanism behind every admin list endpoint (CLAUDE.md rule 10):
 * `?page`, `?per_page`, `?q=`, `?filter[field]=` and `?sort=field|-field`.
 */
final class ListQuery
{
    /**
     * @param  Builder<*>  $query
     * @return LengthAwarePaginator<int, *>
     *
     * @throws ValidationException
     */
    public static function paginate(Builder $query, Request $request, ListDefinition $definition): LengthAwarePaginator
    {
        self::apply($query, $request, $definition);

        $max = (int) config('tfn.pagination.max', 100);
        $default = (int) config('tfn.pagination.default', 15);

        $perPage = max(1, min($max, (int) ($request->query('per_page') ?? $default)));
        $page = max(1, (int) ($request->query('page') ?? 1));

        return $query->paginate(perPage: $perPage, page: $page)->withQueryString();
    }

    /**
     * Validates the request against the definition and applies search, filters and sort (no pagination).
     *
     * @param  Builder<*>  $query
     *
     * @throws ValidationException
     */
    public static function apply(Builder $query, Request $request, ListDefinition $definition): void
    {
        $max = (int) config('tfn.pagination.max', 100);

        $rules = [
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', "max:{$max}"],
            'q' => ['nullable', 'string', 'max:200'],
            'sort' => ['nullable', 'string', 'max:200'],
            'filter' => ['nullable', 'array'],
        ];

        foreach ($definition->filters as $name => $filter) {
            $rules["filter.{$name}"] = $filter->rules();
        }

        $validator = Validator::make($request->query(), $rules);

        $validator->after(function ($validator) use ($request, $definition): void {
            $filters = $request->query('filter');

            if (is_array($filters)) {
                foreach (array_keys($filters) as $name) {
                    if (! array_key_exists((string) $name, $definition->filters)) {
                        $validator->errors()->add("filter.{$name}", "Filtering by [{$name}] is not supported.");
                    }
                }
            }

            foreach (array_keys(self::parseSort($request, $definition)) as $field) {
                if (! array_key_exists($field, $definition->sorts)) {
                    $validator->errors()->add('sort', "Sorting by [{$field}] is not supported.");
                }
            }
        });

        $validator->validate();

        $term = self::searchTerm($request);

        if ($term !== null && $definition->search !== []) {
            $query->where(function (Builder $inner) use ($definition, $term): void {
                foreach ($definition->search as $target) {
                    if ($target instanceof Closure) {
                        $inner->orWhere(function (Builder $nested) use ($target, $term): void {
                            $target($nested, $term);
                        });

                        continue;
                    }

                    $inner->orWhere($inner->qualifyColumn($target), 'like', "%{$term}%");
                }
            });
        }

        $filters = $request->query('filter');

        if (is_array($filters)) {
            foreach ($filters as $name => $value) {
                if ($value === null || $value === '') {
                    continue;
                }

                $definition->filters[(string) $name]->apply($query, $value);
            }
        }

        foreach (self::parseSort($request, $definition) as $field => $direction) {
            $query->orderBy($query->qualifyColumn($definition->sorts[$field]), $direction);
        }

        // Deterministic tie-breaker so pages never overlap.
        $query->orderBy($query->getModel()->getQualifiedKeyName());
    }

    private static function searchTerm(Request $request): ?string
    {
        $raw = $request->query('q');

        if (! is_string($raw)) {
            return null;
        }

        // `%` and `\` are dropped rather than escaped (LIKE escape syntax differs between MySQL and SQLite).
        // A literal `_` stays: it can only widen a match by one character and never exposes extra data.
        $clean = trim(str_replace(['%', '\\'], ' ', $raw));

        return $clean !== '' ? $clean : null;
    }

    /**
     * @return array<string, 'asc'|'desc'>
     */
    private static function parseSort(Request $request, ListDefinition $definition): array
    {
        $raw = $request->query('sort');
        $raw = is_string($raw) && trim($raw) !== '' ? trim($raw) : $definition->defaultSort;

        $sorts = [];

        foreach (explode(',', $raw) as $part) {
            $part = trim($part);

            if ($part === '') {
                continue;
            }

            $direction = str_starts_with($part, '-') ? 'desc' : 'asc';
            $sorts[ltrim($part, '-+')] = $direction;
        }

        return $sorts;
    }
}
