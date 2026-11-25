<?php

declare(strict_types=1);

namespace App\Actions\Admin\Certificates;

use App\Models\Enrolment;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ListReadyToCertify
{
    public function __construct(
        private readonly CertificateEligibility $eligibility,
    ) {}

    /**
     * @return Builder<Enrolment>
     */
    public function query(): Builder
    {
        return $this->eligibility->scopeReady(Enrolment::query()->with(['application', 'programme', 'cohort']));
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: [
                static function (Builder $query, string $term): void {
                    $query->whereHas('application', static function (Builder $application) use ($term): void {
                        $application->where(static function (Builder $inner) use ($term): void {
                            foreach (['name', 'email', 'reference'] as $column) {
                                $inner->orWhere($column, 'like', "%{$term}%");
                            }
                        });
                    });
                },
            ],
            filters: [
                'programme_id' => Filter::exact('programme_id'),
                'cohort_id' => Filter::exact('cohort_id'),
                'status' => Filter::in('status'),
            ],
            sorts: ['activated_at' => 'activated_at', 'created_at' => 'created_at'],
        );
    }
}
