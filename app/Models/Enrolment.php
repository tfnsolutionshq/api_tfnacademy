<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EnrolmentStatus;
use Carbon\CarbonInterface;
use Database\Factories\EnrolmentFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A learner's place on a programme (one per application).
 *
 * @property string $application_id
 * @property string|null $user_id
 * @property string $programme_id
 * @property string|null $cohort_id
 * @property EnrolmentStatus $status
 * @property CarbonInterface|null $activated_at
 * @property CarbonInterface|null $created_at
 */
class Enrolment extends Model
{
    /** @use HasFactory<EnrolmentFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = ['application_id', 'user_id', 'programme_id', 'cohort_id', 'status', 'activated_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => EnrolmentStatus::class, 'activated_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /**
     * @return BelongsTo<Programme, $this>
     */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }

    /**
     * @return BelongsTo<Cohort, $this>
     */
    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class);
    }
}
