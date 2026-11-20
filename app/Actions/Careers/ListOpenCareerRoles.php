<?php

declare(strict_types=1);

namespace App\Actions\Careers;

use App\Models\CareerRole;
use Illuminate\Database\Eloquent\Collection;

/**
 * Lists open career roles, optionally filtered by department.
 */
final class ListOpenCareerRoles
{
    /**
     * @return Collection<int, CareerRole>
     */
    public function handle(?string $department = null): Collection
    {
        $query = CareerRole::query()
            ->open()
            ->orderBy('sort_order')
            ->orderBy('code');

        if ($department !== null && trim($department) !== '') {
            $normalized = strtolower(trim($department));
            $query->whereRaw('LOWER(department) = ?', [$normalized]);
        }

        return $query->get();
    }
}
