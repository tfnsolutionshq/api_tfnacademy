<?php

declare(strict_types=1);

namespace App\Actions\Student\Shared;

use App\Models\Application;
use App\Models\User;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ListOwnApplications
{
    public function __construct(private readonly OwnRecords $own) {}

    /**
     * @return Builder<Application>
     */
    public function query(User $student): Builder
    {
        return $this->own->applications($student)->with(['programme.openCohort', 'cohort', 'scholarship', 'scholarshipDetail']);
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['reference'],
            filters: ['status' => Filter::in('status')],
            sorts: ['submitted_at' => 'submitted_at', 'created_at' => 'created_at'],
        );
    }
}
