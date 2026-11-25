<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Admin\Roles\CreateRole;
use App\Actions\Admin\Roles\PermissionMatrix;
use App\Actions\Admin\Roles\UpdateRoleMatrix;
use App\Http\Requests\Admin\Roles\StoreRoleRequest;
use App\Http\Requests\Admin\Roles\UpdateRoleMatrixRequest;
use App\Http\Resources\Admin\RoleResource;
use App\Models\Role;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class RoleController extends AdminController
{
    /**
     * List roles. Requires permission: roles.view-any.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $definition = new ListDefinition(
            search: ['name'],
            sorts: ['name' => 'name', 'created_at' => 'created_at'],
            defaultSort: 'name',
        );

        return $this->paginated(
            Role::query()->withCount('users')->with('permissions'),
            $request,
            $definition,
            RoleResource::class,
        );
    }

    /**
     * Show one role with its matrix levels and permissions. Requires permission: roles.view.
     */
    public function show(Role $role): RoleResource
    {
        return new RoleResource($role->loadCount('users')->load('permissions'));
    }

    /**
     * The area definitions plus every role's level per area. Requires permission: roles.view-any.
     */
    public function matrix(PermissionMatrix $matrix): JsonResponse
    {
        $areas = collect($matrix->areas())->map(static fn (array $area, string $key): array => [
            'key' => $key,
            'label' => $area['label'],
            'permissions' => $area,
        ])->values()->all();

        $roles = Role::query()->with('permissions')->orderBy('name')->get()->map(
            static fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'editable' => $role->name !== 'super-admin',
                'levels' => $matrix->levelsForRole($role),
            ],
        )->all();

        return $this->ok(['levels' => PermissionMatrix::LEVELS, 'areas' => $areas, 'roles' => $roles]);
    }

    /**
     * Create a custom role (copy of admissions-officer by default). Requires permission: roles.create.
     */
    public function store(StoreRoleRequest $request, CreateRole $createRole): JsonResponse
    {
        $role = $createRole->handle(
            $this->actor($request),
            (string) $request->validated('name'),
            $request->validated('copy_from'),
        );

        return $this->created(new RoleResource($role->loadCount('users')));
    }

    /**
     * Set per-area levels for a role; effective immediately. Requires permission: roles.assign-permissions.
     */
    public function updateMatrix(UpdateRoleMatrixRequest $request, Role $role, UpdateRoleMatrix $updateRoleMatrix): RoleResource
    {
        $role = $updateRoleMatrix->handle($this->actor($request), $role, $request->levels());

        return new RoleResource($role->loadCount('users')->load('permissions'));
    }
}
