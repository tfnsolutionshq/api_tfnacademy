<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\HubPlan;
use App\Support\Money;
use Database\Factories\HubPriceFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per-plan pricing (in kobo) for a TFN Hub space.
 *
 * @property string $id
 * @property string $space_id
 * @property HubPlan $plan
 * @property int $price_kobo
 * @property string $currency
 * @property-read HubSpace $space
 */
class HubPrice extends Model
{
    /** @use HasFactory<HubPriceFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'space_id',
        'plan',
        'price_kobo',
        'currency',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'plan' => HubPlan::class,
            'price_kobo' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<HubSpace, $this>
     */
    public function space(): BelongsTo
    {
        return $this->belongsTo(HubSpace::class, 'space_id');
    }

    public function money(): Money
    {
        return Money::fromKobo($this->price_kobo, $this->currency);
    }
}
