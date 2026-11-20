<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\HubPlan;
use Database\Factories\HubSpaceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Co-working or training space in TFN Hub.
 *
 * @property string $id
 * @property string $slug
 * @property string $name
 * @property int $capacity
 * @property string $description
 * @property list<string> $features
 * @property bool $price_per_seat
 * @property string $icon
 * @property string|null $badge
 * @property bool $is_active
 * @property int $sort_order
 * @property-read Collection<int, HubPrice> $prices
 * @property-read Collection<int, HubBooking> $bookings
 */
class HubSpace extends Model
{
    /** @use HasFactory<HubSpaceFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'slug',
        'name',
        'capacity',
        'description',
        'features',
        'price_per_seat',
        'icon',
        'badge',
        'is_active',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'features' => 'array',
            'price_per_seat' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @param  Builder<HubSpace>  $query
     * @return Builder<HubSpace>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @return HasMany<HubPrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(HubPrice::class, 'space_id');
    }

    /**
     * @return HasMany<HubBooking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(HubBooking::class, 'space_id');
    }

    /**
     * Spaces not priced per seat (e.g. Training room, Enclosed meeting room) are booked exclusively.
     */
    public function isExclusive(): bool
    {
        return ! $this->price_per_seat;
    }

    public function priceForPlan(HubPlan $plan): ?HubPrice
    {
        if ($this->relationLoaded('prices')) {
            return $this->prices->firstWhere('plan', $plan);
        }

        return $this->prices()->where('plan', $plan->value)->first();
    }
}
