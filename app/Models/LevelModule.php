<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\LevelModuleFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ordered curriculum module inside a programme level.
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
        ];
    }

    /**
     * @return BelongsTo<ProgrammeLevel, $this>
     */
    public function level(): BelongsTo
    {
        return $this->belongsTo(ProgrammeLevel::class, 'programme_level_id');
    }
}
