<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\QuizAttemptStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One try at a quiz. `snapshot` holds what the learner was shown (questions, shuffled options, the correct position) and
 * is hidden: it is never serialised, only read by the grading code.
 *
 * @property string $id
 * @property string $enrolment_id
 * @property string $module_item_id
 * @property int $number
 * @property QuizAttemptStatus $status
 * @property CarbonInterface $started_at
 * @property CarbonInterface $expires_at
 * @property CarbonInterface|null $submitted_at
 * @property bool $auto_submitted
 * @property array{questions: list<array{id: string, prompt: string, options: list<string>, correct_position: int, explanation: string|null}>} $snapshot
 * @property int $question_count
 * @property int|null $correct_count
 * @property string|null $percent
 * @property int $pass_percent
 * @property bool|null $passed
 */
class QuizAttempt extends Model
{
    use HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'enrolment_id', 'module_item_id', 'number', 'status', 'started_at', 'expires_at', 'submitted_at', 'auto_submitted',
        'snapshot', 'question_count', 'correct_count', 'percent', 'pass_percent', 'passed',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['snapshot'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'status' => QuizAttemptStatus::class,
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'submitted_at' => 'datetime',
            'auto_submitted' => 'boolean',
            'snapshot' => 'array',
            'question_count' => 'integer',
            'correct_count' => 'integer',
            'pass_percent' => 'integer',
            'passed' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Enrolment, $this>
     */
    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(Enrolment::class);
    }

    /**
     * @return BelongsTo<ModuleItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(ModuleItem::class, 'module_item_id');
    }

    /**
     * @return HasMany<QuizAttemptAnswer, $this>
     */
    public function answers(): HasMany
    {
        return $this->hasMany(QuizAttemptAnswer::class);
    }

    public function isOpen(): bool
    {
        return $this->status === QuizAttemptStatus::InProgress && $this->expires_at->isFuture();
    }
}
