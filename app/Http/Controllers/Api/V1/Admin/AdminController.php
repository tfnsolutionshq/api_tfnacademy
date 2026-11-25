<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Models\User;
use App\Support\ListQuery\ListDefinition;
use App\Support\ListQuery\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use RuntimeException;

/**
 * Base for admin controllers: thin helpers on top of the shared envelope and list-query mechanism.
 */
abstract class AdminController extends ApiController
{
    /**
     * Runs the shared list mechanism (search, filter, sort, pagination) and returns `{data, meta, links}`.
     *
     * @param  Builder<*>  $query
     * @param  class-string<JsonResource>  $resource
     */
    protected function paginated(Builder $query, Request $request, ListDefinition $definition, string $resource): AnonymousResourceCollection
    {
        return $resource::collection(ListQuery::paginate($query, $request, $definition));
    }

    protected function actor(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new RuntimeException('Admin routes require an authenticated user.');
        }

        return $user;
    }
}
