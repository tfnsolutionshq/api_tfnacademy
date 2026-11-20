<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\KidsProgrammeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Kids & Teens programme track offered by TFN Academy.
 *
 * @property string $id
 * @property string $slug
 * @property string $name
 * @property string $description
 * @property string $icon
 * @property list<string> $tags
 * @property int $sort_order
 * @property bool $is_active
 */
class KidsProgramme extends Model
{
    /** @use HasFactory<KidsProgrammeFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'slug',
        'name',
        'description',
        'icon',
        'tags',
        'sort_order',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<KidsProgramme>  $query
     * @return Builder<KidsProgramme>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order');
    }

    /**
     * @return HasMany<KidsRegistration, $this>
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(KidsRegistration::class);
    }
}
