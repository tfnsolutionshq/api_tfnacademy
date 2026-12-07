<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ProgrammeCategoryFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Programme category grouping (e.g. Software & Web, Data & AI).
 */
class ProgrammeCategory extends Model
{
    /** @use HasFactory<ProgrammeCategoryFactory> */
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
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return HasMany<Programme, $this>
     */
    public function programmes(): HasMany
    {
        return $this->hasMany(Programme::class, 'category_id')->orderBy('sort_order');
    }

    /**
     * @return HasMany<Programme, $this>
     */
    public function publishedProgrammes(): HasMany
    {
        return $this->programmes()->where('is_published', true);
    }
}
