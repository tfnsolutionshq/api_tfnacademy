<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ProgrammeLevelKind;
use Database\Factories\ProgrammeLevelFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Curriculum level within a programme (Beginner, Advanced, or Single course).
 *
 * @property ProgrammeLevelKind $kind
 */
class ProgrammeLevel extends Model
{
    /** @use HasFactory<ProgrammeLevelFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'programme_id',
        'kind',
        'sort_order',
        'prerequisites',
        'expectations',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ProgrammeLevelKind::class,
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Programme, $this>
     */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }

    /**
     * @return HasMany<LevelModule, $this>
     */
    public function modules(): HasMany
    {
        return $this->hasMany(LevelModule::class)->orderBy('sort_order');
    }

    /**
     * @return HasMany<LevelProject, $this>
     */
    public function projects(): HasMany
    {
        return $this->hasMany(LevelProject::class)->orderBy('sort_order');
    }
}
