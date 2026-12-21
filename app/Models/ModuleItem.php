<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ItemType;
use Carbon\CarbonInterface;
use Database\Factories\ModuleItemFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One piece of learning content inside a module.
 *
 * @property string $id
 * @property string $level_module_id
 * @property ItemType $type
 * @property string $title
 * @property int $sort_order
 * @property int|null $duration_minutes
 * @property bool $is_published
 * @property string|null $media_asset_id
 * @property string|null $external_url
 * @property string|null $instructions
 * @property CarbonInterface|null $due_at
 * @property int|null $max_score
 * @property string|null $class_session_id
 * @property int|null $time_limit_minutes
 * @property int|null $pass_percent
 * @property int|null $max_attempts
 * @property bool $allow_review
 */
class ModuleItem extends Model
{
    /** @use HasFactory<ModuleItemFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'level_module_id',
        'type',
        'title',
        'sort_order',
        'duration_minutes',
        'is_published',
        'media_asset_id',
        'external_url',
        'instructions',
        'due_at',
        'max_score',
        'class_session_id',
        'time_limit_minutes',
        'pass_percent',
        'max_attempts',
        'allow_review',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ItemType::class,
            'sort_order' => 'integer',
            'duration_minutes' => 'integer',
            'is_published' => 'boolean',
            'due_at' => 'datetime',
            'max_score' => 'integer',
            'time_limit_minutes' => 'integer',
            'pass_percent' => 'integer',
            'max_attempts' => 'integer',
            'allow_review' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<LevelModule, $this>
     */
    public function module(): BelongsTo
    {
        return $this->belongsTo(LevelModule::class, 'level_module_id');
    }

    /**
     * @return BelongsTo<MediaAsset, $this>
     */
    public function mediaAsset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class);
    }

    /**
     * @return BelongsTo<ClassSession, $this>
     */
    public function classSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class);
    }

    /**
     * @return HasMany<AssignmentSubmission, $this>
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(AssignmentSubmission::class);
    }

    /**
     * @return HasMany<QuizQuestion, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<QuizAttempt, $this>
     */
    public function attempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }
}
