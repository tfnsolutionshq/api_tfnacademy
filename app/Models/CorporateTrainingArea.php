<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CorporateTrainingAreaFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Corporate training focus area displayed on the corporate page and selectable in proposal requests.
 *
 * @property string $id
 * @property string $slug
 * @property string $name
 * @property string $description
 * @property string $icon
 * @property int $sort_order
 * @property bool $is_active
 */
class CorporateTrainingArea extends Model
{
    /** @use HasFactory<CorporateTrainingAreaFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'slug',
        'name',
        'description',
        'icon',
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
     * @param  Builder<CorporateTrainingArea>  $query
     * @return Builder<CorporateTrainingArea>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order');
    }
}
