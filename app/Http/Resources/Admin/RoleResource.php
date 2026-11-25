<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Actions\Admin\Roles\PermissionMatrix;
use App\Models\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Request;

/**
 * @mixin Role
 */
class RoleResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $matrix = app(PermissionMatrix::class);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'is_system' => array_key_exists($this->name, RolesAndPermissionsSeeder::roles()),
            'editable' => $this->name !== 'super-admin',
            'users_count' => $this->whenCounted('users'),
            'permissions' => $this->whenLoaded(
                'permissions',
                fn (): array => $this->permissions->pluck('name')->sort()->values()->all(),
            ),
            'matrix' => $this->whenLoaded(
                'permissions',
                fn (): array => $matrix->levelsForRole($this->resource),
            ),
            'created_at' => $this->iso($this->created_at),
        ];
    }
}
