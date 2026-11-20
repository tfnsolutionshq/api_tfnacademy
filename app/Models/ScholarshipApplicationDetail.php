<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ScholarshipDecision;
use Carbon\CarbonInterface;
use Database\Factories\ScholarshipApplicationDetailFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Scholarship-specific narrative, supporting document, test, and decision details.
 *
 * @property string $id
 * @property string $application_id
 * @property string $motivation
 * @property string $supporting_info
 * @property string|null $financial_circumstances
 * @property string|null $document_path
 * @property CarbonInterface|null $test_link_sent_at
 * @property int|null $test_score
 * @property ScholarshipDecision $decision
 * @property CarbonInterface|null $decided_at
 * @property string|null $decided_by
 * @property string|null $decision_note
 * @property CarbonInterface|null $decision_due_at
 */
class ScholarshipApplicationDetail extends Model
{
    /** @use HasFactory<ScholarshipApplicationDetailFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'application_id',
        'motivation',
        'supporting_info',
        'financial_circumstances',
        'document_path',
        'test_link_sent_at',
        'test_score',
        'decision',
        'decided_at',
        'decided_by',
        'decision_note',
        'decision_due_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'financial_circumstances',
        'document_path',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'financial_circumstances' => 'encrypted',
            'test_link_sent_at' => 'datetime',
            'test_score' => 'integer',
            'decision' => ScholarshipDecision::class,
            'decided_at' => 'datetime',
            'decision_due_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
