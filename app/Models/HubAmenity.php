<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\HubAmenityFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Facility amenity included with TFN Hub spaces.
 *
 * @property string $id
 * @property string $slug
 * @property string $icon
 * @property string $title
 * @property string $description
 * @property int $sort_order
 * @property bool $is_active
 */
class HubAmenity extends Model
{
    /** @use HasFactory<HubAmenityFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'slug',
        'icon',
        'title',
        'description',
        'sort_order',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<HubAmenity>  $query
     * @return Builder<HubAmenity>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
