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
 * One try at the scholarship aptitude test. `snapshot` holds what the applicant was shown (questions, shuffled options,
 * the correct position) and is hidden: it is never serialised, only read by the grading code.
 *
 * @property string $id
 * @property string $application_id
 * @property int $number
 * @property QuizAttemptStatus $status
 * @property CarbonInterface $started_at
 * @property CarbonInterface $expires_at
 * @property CarbonInterface|null $submitted_at
 * @property bool $auto_submitted
 * @property array{questions: list<array{id: string, prompt: string, options: list<string>, correct_position: int, explanation: string|null}>} $snapshot
 * @property int $question_count
 * @property int|null $correct_count
 * @property int|null $score
 * @property int $pass_mark
 * @property bool|null $passed
 */
class AptitudeAttempt extends Model
{
    use HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'application_id', 'number', 'status', 'started_at', 'expires_at', 'submitted_at', 'auto_submitted',
        'snapshot', 'question_count', 'correct_count', 'score', 'pass_mark', 'passed',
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
            'score' => 'integer',
            'pass_mark' => 'integer',
            'passed' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /**
     * @return HasMany<AptitudeAttemptAnswer, $this>
     */
    public function answers(): HasMany
    {
        return $this->hasMany(AptitudeAttemptAnswer::class);
    }
}
