<?php

declare(strict_types=1);

namespace App\Actions\Admin\Roles;

use App\Models\Role;

/**
 * Translates between the spec's per-area read/write/delete levels and granular `resource.action` permissions.
 */
final class PermissionMatrix
{
    public const LEVELS = ['none', 'read', 'write', 'delete'];

    /**
     * @return array<string, array{label: string, read: list<string>, write: list<string>, delete: list<string>}>
     */
    public function areas(): array
    {
        /** @var array<string, array{label: string, read: list<string>, write: list<string>, delete: list<string>}> $areas */
        $areas = config('admin-areas');

        return $areas;
    }

    /**
     * Cumulative permission set for an area at a level.
     *
     * @return list<string>
     */
    public function permissionsFor(string $area, string $level): array
    {
        $definition = $this->areas()[$area];

        return match ($level) {
            'read' => $definition['read'],
            'write' => [...$definition['read'], ...$definition['write']],
            'delete' => [...$definition['read'], ...$definition['write'], ...$definition['delete']],
            default => [],
        };
    }

    /**
     * Every permission that belongs to some area.
     *
     * @return list<string>
     */
    public function allAreaPermissions(): array
    {
        $all = [];

        foreach (array_keys($this->areas()) as $area) {
            $all = [...$all, ...$this->permissionsFor($area, 'delete')];
        }

        return array_values(array_unique($all));
    }

    /**
     * Highest level fully satisfied by the held permissions, and whether the held set differs from that level exactly.
     *
     * @param  list<string>  $held
     * @return array{level: string, custom: bool}
     */
    public function levelFor(string $area, array $held): array
    {
        $level = 'none';

        foreach (['read', 'write', 'delete'] as $candidate) {
            $needed = $this->permissionsFor($area, $candidate);

            if ($needed === [] || array_diff($needed, $held) !== []) {
                break;
            }

            $level = $candidate;
        }

        $areaPermissions = $this->permissionsFor($area, 'delete');
        $heldInArea = array_values(array_intersect($held, $areaPermissions));
        $expected = $this->permissionsFor($area, $level);

        $custom = array_diff($heldInArea, $expected) !== [] || array_diff($expected, $heldInArea) !== [];

        return ['level' => $level, 'custom' => $custom];
    }

    /**
     * @return array<string, array{level: string, custom: bool}>
     */
    public function levelsForRole(Role $role): array
    {
        /** @var list<string> $held */
        $held = $role->permissions->pluck('name')->all();

        $levels = [];

        foreach (array_keys($this->areas()) as $area) {
            $levels[$area] = $this->levelFor($area, $held);
        }

        return $levels;
    }
}
