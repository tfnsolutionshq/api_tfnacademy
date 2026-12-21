<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\LevelModuleFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ordered curriculum module inside a programme level. Students see it only once it is published.
 *
 * @property bool $is_published
 * @property int|null $unlock_week
 */
class LevelModule extends Model
{
    /** @use HasFactory<LevelModuleFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'programme_level_id',
        'sort_order',
        'name',
        'description',
        'is_capstone',
        'is_certification_prep',
        'is_published',
        'unlock_week',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_capstone' => 'boolean',
            'is_certification_prep' => 'boolean',
            'is_published' => 'boolean',
            'unlock_week' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ProgrammeLevel, $this>
     */
    public function level(): BelongsTo
    {
        return $this->belongsTo(ProgrammeLevel::class, 'programme_level_id');
    }

    /**
     * @return HasMany<ModuleItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ModuleItem::class)->orderBy('sort_order')->orderBy('id');
    }
}
