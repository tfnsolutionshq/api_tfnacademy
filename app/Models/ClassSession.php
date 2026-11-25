<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SessionMode;
use Carbon\CarbonInterface;
use Database\Factories\ClassSessionFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A scheduled class meeting of a cohort.
 *
 * @property string $cohort_id
 * @property string $title
 * @property CarbonInterface $starts_at
 * @property CarbonInterface $ends_at
 * @property SessionMode $mode
 * @property string|null $location
 * @property string|null $link
 */
class ClassSession extends Model
{
    /** @use HasFactory<ClassSessionFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = ['cohort_id', 'title', 'starts_at', 'ends_at', 'mode', 'location', 'link'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'mode' => SessionMode::class];
    }

    /**
     * @return BelongsTo<Cohort, $this>
     */
    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class);
    }

    /**
     * @return HasMany<SessionAttendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(SessionAttendance::class);
    }
}
