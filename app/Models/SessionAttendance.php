<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Whether an enrolled learner attended a class session.
 *
 * @property string $class_session_id
 * @property string $enrolment_id
 * @property bool $present
 */
class SessionAttendance extends Model
{
    use HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = ['class_session_id', 'enrolment_id', 'present'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['present' => 'boolean'];
    }

    /**
     * @return BelongsTo<Enrolment, $this>
     */
    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(Enrolment::class);
    }
}
