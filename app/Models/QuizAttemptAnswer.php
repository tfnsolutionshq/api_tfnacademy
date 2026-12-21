<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The option a learner picked for one question of an attempt, as a position in the order they were shown.
 *
 * @property string $id
 * @property string $quiz_attempt_id
 * @property string $question_id
 * @property int $position
 * @property CarbonInterface $answered_at
 */
class QuizAttemptAnswer extends Model
{
    use HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = ['quiz_attempt_id', 'question_id', 'position', 'answered_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['position' => 'integer', 'answered_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<QuizAttempt, $this>
     */
    public function attempt(): BelongsTo
    {
        return $this->belongsTo(QuizAttempt::class, 'quiz_attempt_id');
    }
}
