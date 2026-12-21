<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The position (in the order shown) an applicant chose for one question. Saved at once; never logged.
 *
 * @property string $id
 * @property string $aptitude_attempt_id
 * @property string $question_id
 * @property int $position
 * @property CarbonInterface $answered_at
 */
class AptitudeAttemptAnswer extends Model
{
    use HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = ['aptitude_attempt_id', 'question_id', 'position', 'answered_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['position' => 'integer', 'answered_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<AptitudeAttempt, $this>
     */
    public function attempt(): BelongsTo
    {
        return $this->belongsTo(AptitudeAttempt::class, 'aptitude_attempt_id');
    }
}
