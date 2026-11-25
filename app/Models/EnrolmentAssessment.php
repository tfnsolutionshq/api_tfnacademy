<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * What staff record about a learner for certification. Attendance is computed from sessions, not stored here.
 *
 * @property string $enrolment_id
 * @property int|null $completion_percent
 * @property int|null $average_grade
 * @property bool $capstone_approved
 * @property bool $facilitator_recommended
 * @property string|null $recorded_by
 */
class EnrolmentAssessment extends Model
{
    use HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'enrolment_id', 'completion_percent', 'average_grade', 'capstone_approved', 'facilitator_recommended', 'recorded_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'completion_percent' => 'integer',
            'average_grade' => 'integer',
            'capstone_approved' => 'boolean',
            'facilitator_recommended' => 'boolean',
        ];
    }
}
