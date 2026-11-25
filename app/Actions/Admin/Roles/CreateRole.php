<?php

declare(strict_types=1);

namespace App\Actions\Admin\Roles;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates a custom role. Per the spec it starts as a copy of `admissions-officer` unless told otherwise.
 */
final class CreateRole
{
    public const DEFAULT_TEMPLATE = 'admissions-officer';

    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    public function handle(User $actor, string $name, ?string $copyFrom = null): Role
    {
        return DB::transaction(function () use ($actor, $name, $copyFrom): Role {
            $role = Role::query()->create([
                'name' => $name,
                'guard_name' => RolesAndPermissionsSeeder::GUARD,
            ]);

            $templateName = $copyFrom ?? self::DEFAULT_TEMPLATE;
            $template = Role::query()
                ->where('name', $templateName)
                ->where('guard_name', RolesAndPermissionsSeeder::GUARD)
                ->first();

            // super-admin holds no explicit permissions, so copying it would silently create an empty role.
            if ($template !== null && $template->name !== 'super-admin') {
                $role->syncPermissions($template->permissions);
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $this->audit->record(
                actor: $actor,
                action: 'role.created',
                target: $role,
                metadata: ['role' => $role->name, 'copied_from' => $template?->name],
                text: "Created role {$role->name}",
            );

            return $role->load('permissions');
        });
    }
}
