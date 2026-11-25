<?php

declare(strict_types=1);

namespace App\Actions\Admin\Audit;

use App\Enums\AuditKind;
use App\Models\AuditLog;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

/**
 * Query + list definition for GET /admin/activity.
 */
final class ListActivity
{
    /**
     * @return Builder<AuditLog>
     */
    public function query(): Builder
    {
        return AuditLog::query()->with('actor');
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['action', 'actor_email', 'text'],
            filters: [
                // Rows written before `kind` existed (kind IS NULL) are classified by their action prefix.
                'kind' => Filter::custom(
                    static function (Builder $query, mixed $value): void {
                        $kind = AuditKind::from((string) $value);

                        $query->where(function (Builder $inner) use ($kind): void {
                            $inner->where('kind', $kind->value)
                                ->orWhere(function (Builder $legacy) use ($kind): void {
                                    $legacy->whereNull('kind')->where(function (Builder $prefixes) use ($kind): void {
                                        foreach ($kind->prefixes() as $prefix) {
                                            $prefixes->orWhere('action', 'like', $prefix.'.%');
                                        }
                                    });
                                });
                        });
                    },
                    ['string', 'in:'.implode(',', array_column(AuditKind::cases(), 'value'))],
                ),
                'actor_id' => Filter::exact('actor_id'),
                'action' => Filter::exact('action'),
                'from' => Filter::from('created_at'),
                'to' => Filter::to('created_at'),
            ],
            sorts: [
                'created_at' => 'created_at',
                'action' => 'action',
            ],
            defaultSort: '-created_at',
        );
    }
}
