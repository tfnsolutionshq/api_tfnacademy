<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\HubPlan;
use Database\Factories\HubPlanConfigFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Configured TFN Hub booking plan metadata and maximum booking units.
 *
 * @property string $id
 * @property HubPlan $code
 * @property string $label
 * @property string $unit
 * @property string $description
 * @property int $max_units
 * @property int $sort_order
 * @property bool $is_active
 */
class HubPlanConfig extends Model
{
    /** @use HasFactory<HubPlanConfigFactory> */
    use HasFactory, HasUuids;

    protected $table = 'hub_plans';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'label',
        'unit',
        'description',
        'max_units',
        'sort_order',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'code' => HubPlan::class,
            'max_units' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<HubPlanConfig>  $query
     * @return Builder<HubPlanConfig>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public static function maxUnitsFor(HubPlan $plan): int
    {
        $configured = static::query()
            ->where('code', $plan->value)
            ->value('max_units');

        if ($configured !== null) {
            return max(1, (int) $configured);
        }

        return max(
            1,
            (int) config("tfn.hub.plans.{$plan->value}.max_units", $plan->defaultMaxUnits()),
        );
    }
}
