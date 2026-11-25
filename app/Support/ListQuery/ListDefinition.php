<?php

declare(strict_types=1);

namespace App\Support\ListQuery;

use Closure;

/**
 * Declares what an admin list endpoint allows: searchable columns, filters and sorts.
 * Anything not declared here is rejected with a 422 by {@see ListQuery}.
 */
final readonly class ListDefinition
{
    /**
     * @param  list<string|Closure>  $search  column names, or closures `fn (Builder $query, string $term)` that add a where clause
     * @param  array<string, Filter>  $filters  filter name => filter
     * @param  array<string, string>  $sorts  public sort name => column
     */
    public function __construct(
        public array $search = [],
        public array $filters = [],
        public array $sorts = [],
        public string $defaultSort = '-created_at',
    ) {}
}
