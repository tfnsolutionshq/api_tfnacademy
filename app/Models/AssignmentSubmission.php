<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SubmissionStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A learner's work for an assignment item. Score and feedback are for the learner only once graded.
 *
 * @property string $id
 * @property string $enrolment_id
 * @property string $module_item_id
 * @property string|null $notes
 * @property string|null $link
 * @property SubmissionStatus $status
 * @property bool $is_late
 * @property CarbonInterface $submitted_at
 * @property int|null $score
 * @property string|null $feedback
 * @property string|null $graded_by
 * @property CarbonInterface|null $graded_at
 */
class AssignmentSubmission extends Model
{
    use HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'enrolment_id',
        'module_item_id',
        'notes',
        'link',
        'status',
        'is_late',
        'submitted_at',
        'score',
        'feedback',
        'graded_by',
        'graded_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubmissionStatus::class,
            'is_late' => 'boolean',
            'submitted_at' => 'datetime',
            'score' => 'integer',
            'graded_at' => 'datetime',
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
}
