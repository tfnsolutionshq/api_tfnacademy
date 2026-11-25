<?php

declare(strict_types=1);

namespace App\Actions\Admin\Roles;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\AdminAccessSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Applies per-area levels to a role. Takes effect immediately (permission cache is reset).
 */
final class UpdateRoleMatrix
{
    public function __construct(
        private readonly PermissionMatrix $matrix,
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  array<string, string>  $levels  area => none|read|write|delete (areas not listed are left unchanged)
     */
    public function handle(User $actor, Role $role, array $levels): Role
    {
        if ($role->name === 'super-admin') {
            throw new ConflictHttpException('The super-admin role has access to everything and cannot be edited.');
        }

        return DB::transaction(function () use ($actor, $role, $levels): Role {
            $role = Role::query()->whereKey($role->getKey())->lockForUpdate()->firstOrFail();
            $role->load('permissions');

            $before = $this->matrix->levelsForRole($role);
            $held = $role->permissions->pluck('name')->all();

            foreach ($levels as $area => $level) {
                $areaPermissions = $this->matrix->permissionsFor($area, 'delete');
                $held = array_values(array_diff($held, $areaPermissions));
                $held = [...$held, ...$this->matrix->permissionsFor($area, $level)];
            }

            $held = array_values(array_unique(array_diff($held, [AdminAccessSeeder::PERMISSION])));

            // The staff pass follows the matrix: any area permission means the role can use the admin API.
            $areaPermissions = $this->matrix->allAreaPermissions();
            $hasAreaPermission = array_intersect($held, $areaPermissions) !== [];

            if ($hasAreaPermission) {
                $held[] = AdminAccessSeeder::PERMISSION;
            }

            $permissions = array_map(
                static fn (string $name): Permission => Permission::query()->firstOrCreate([
                    'name' => $name,
                    'guard_name' => RolesAndPermissionsSeeder::GUARD,
                ]),
                $held,
            );

            $role->syncPermissions($permissions);

            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $role->load('permissions');
            $after = $this->matrix->levelsForRole($role);

            $this->audit->record(
                actor: $actor,
                action: 'role.matrix_updated',
                target: $role,
                metadata: [
                    'role' => $role->name,
                    'before' => array_map(static fn (array $v): string => $v['level'], $before),
                    'after' => array_map(static fn (array $v): string => $v['level'], $after),
                ],
                text: "Updated the permission matrix for role {$role->name}",
            );

            return $role;
        });
    }
}
