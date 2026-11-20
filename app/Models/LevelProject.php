<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\LevelProjectFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hands-on project inside a programme level.
 */
class LevelProject extends Model
{
    /** @use HasFactory<LevelProjectFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'programme_level_id',
        'sort_order',
        'label',
        'description',
        'is_capstone',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_capstone' => 'boolean',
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
