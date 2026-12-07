<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CohortMode;
use App\Enums\CohortStatus;
use App\Support\Money;
use Carbon\CarbonInterface;
use Database\Factories\CohortFactory;
use DomainException;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Scheduled or unscheduled intake cohort belonging to a programme.
 *
 * @property CarbonInterface|null $start_date
 * @property CarbonInterface|null $end_date
 * @property int $seats_total
 * @property int $seats_reserved
 * @property int $seats_taken
 * @property CohortStatus $status
 * @property CohortMode|null $mode
 * @property string|null $venue
 * @property list<string>|null $weekly_days
 * @property string|null $start_time
 * @property int|null $session_minutes
 * @property int|null $programme_version
 * @property-read int $seats_available
 */
class Cohort extends Model
{
    /** @use HasFactory<CohortFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * @return HasMany<ClassroomPost, $this>
     */
    public function classroomPosts(): HasMany
    {
        return $this->hasMany(ClassroomPost::class);
    }

    /**
     * @var list<string>
     */
    protected $fillable = [
        'programme_id',
        'name',
        'start_date',
        'end_date',
        'seats_total',
        'seats_reserved',
        'seats_taken',
        'fee_kobo',
        'currency',
        'whatsapp_link',
        'status',
        'mode',
        'venue',
        'weekly_days',
        'start_time',
        'session_minutes',
        'programme_version',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'seats_total' => 'integer',
            'seats_reserved' => 'integer',
            'seats_taken' => 'integer',
            'fee_kobo' => 'integer',
            'status' => CohortStatus::class,
            'mode' => CohortMode::class,
            'weekly_days' => 'array',
            'session_minutes' => 'integer',
            'programme_version' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Cohort $cohort): void {
            if ($cohort->seats_total < 0 || $cohort->seats_reserved < 0 || $cohort->seats_taken < 0) {
                throw new DomainException('Cohort seat counts cannot be negative.');
            }

            if (($cohort->seats_reserved + $cohort->seats_taken) > $cohort->seats_total) {
                throw new DomainException('Cohort reserved and taken seats cannot exceed total seats.');
            }
        });
    }

    /**
     * @return BelongsTo<Programme, $this>
     */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }

    /**
     * @return HasMany<SeatReservation, $this>
     */
    public function seatReservations(): HasMany
    {
        return $this->hasMany(SeatReservation::class);
    }

    /**
     * @return HasMany<CohortFacilitator, $this>
     */
    public function facilitators(): HasMany
    {
        return $this->hasMany(CohortFacilitator::class);
    }

    /**
     * @return HasMany<Enrolment, $this>
     */
    public function enrolments(): HasMany
    {
        return $this->hasMany(Enrolment::class);
    }

    /**
     * @return HasMany<ClassSession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(ClassSession::class);
    }

    /**
     * @return HasMany<Application, $this>
     */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    /**
     * @return Attribute<int<0, max>, never>
     */
    protected function seatsAvailable(): Attribute
    {
        return Attribute::get(
            fn (): int => max(0, $this->seats_total - $this->seats_reserved - $this->seats_taken)
        );
    }

    /**
     * The fee for this intake: the cohort's own fee, else the programme's price override, else the standard fee.
     * Pass the programme when it is already in hand; otherwise it is looked up (one query unless loaded).
     */
    public function effectiveFeeKobo(?int $defaultFeeKobo = null, ?Programme $programme = null): int
    {
        if ($this->fee_kobo !== null) {
            return $this->fee_kobo;
        }

        $override = match (true) {
            $programme !== null => $programme->price_override_kobo,
            $this->relationLoaded('programme') => $this->programme?->price_override_kobo,
            default => $this->programme()->value('price_override_kobo'),
        };

        return $override !== null ? (int) $override : ($defaultFeeKobo ?? Setting::courseFeeKobo());
    }

    public function effectiveMoney(?int $defaultFeeKobo = null, ?Programme $programme = null): Money
    {
        return Money::fromKobo(
            $this->effectiveFeeKobo($defaultFeeKobo, $programme),
            $this->currency !== '' ? $this->currency : (string) config('tfn.currency', 'NGN')
        );
    }
}
