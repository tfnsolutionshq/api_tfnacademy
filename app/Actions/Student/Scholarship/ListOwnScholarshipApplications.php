<?php

declare(strict_types=1);

namespace App\Actions\Student\Scholarship;

use App\Actions\Student\Shared\OwnRecords;
use App\Enums\ApplicationType;
use App\Models\Application;
use App\Models\User;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ListOwnScholarshipApplications
{
    public function __construct(private readonly OwnRecords $own) {}

    /**
     * @return Builder<Application>
     */
    public function query(User $student): Builder
    {
        return $this->own->applications($student)
            ->where('type', ApplicationType::Scholarship->value)
            ->with(['programme', 'cohort', 'scholarship', 'scholarshipDetail']);
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['reference'],
            filters: ['programme_id' => Filter::exact('programme_id')],
            sorts: ['submitted_at' => 'submitted_at', 'created_at' => 'created_at'],
            defaultSort: '-created_at',
        );
    }
}
