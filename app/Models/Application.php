<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ApplicationStatus;
use App\Enums\ApplicationType;
use App\Enums\StartingPoint;
use App\Enums\TrainingEnvironment;
use Carbon\CarbonInterface;
use Database\Factories\ApplicationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;

/**
 * Learner enrolment or scholarship application.
 *
 * @property string $id
 * @property string $reference
 * @property ApplicationType $type
 * @property ApplicationStatus $status
 * @property string $programme_id
 * @property string|null $cohort_id
 * @property string|null $scholarship_id
 * @property StartingPoint $starting_point
 * @property string $name
 * @property string $gender
 * @property CarbonInterface|null $dob
 * @property string|null $guardian_name
 * @property string|null $guardian_phone
 * @property string $email
 * @property string $phone
 * @property string $whatsapp
 * @property string $state
 * @property string $address
 * @property string $education_level
 * @property string $current_status
 * @property string|null $heard_about
 * @property TrainingEnvironment $environment
 * @property CarbonInterface $consent_at
 * @property string $consent_version
 * @property string|null $consent_ip
 * @property string $status_token_hash
 * @property CarbonInterface|null $submitted_at
 */
class Application extends Model
{
    /** @use HasFactory<ApplicationFactory> */
    use HasFactory, HasUuids, Notifiable, SoftDeletes;

    /** `consent_version` of applications an admin recorded for a student; they are not inbox requests. */
    public const CONSENT_ADMIN_RECORDED = 'admin-recorded';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'reference',
        'type',
        'status',
        'programme_id',
        'cohort_id',
        'scholarship_id',
        'starting_point',
        'name',
        'gender',
        'dob',
        'guardian_name',
        'guardian_phone',
        'email',
        'phone',
        'whatsapp',
        'state',
        'address',
        'education_level',
        'current_status',
        'heard_about',
        'environment',
        'consent_at',
        'consent_version',
        'consent_ip',
        'status_token_hash',
        'submitted_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'status_token_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ApplicationType::class,
            'status' => ApplicationStatus::class,
            'starting_point' => StartingPoint::class,
            'dob' => 'date',
            'environment' => TrainingEnvironment::class,
            'consent_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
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

    /**
     * @return BelongsTo<Scholarship, $this>
     */
    public function scholarship(): BelongsTo
    {
        return $this->belongsTo(Scholarship::class);
    }

    /**
     * @return HasOne<ScholarshipApplicationDetail, $this>
     */
    public function scholarshipDetail(): HasOne
    {
        return $this->hasOne(ScholarshipApplicationDetail::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasMany<SeatReservation, $this>
     */
    public function seatReservations(): HasMany
    {
        return $this->hasMany(SeatReservation::class);
    }

    public static function hashStatusToken(string $plainToken): string
    {
        return hash_hmac('sha256', $plainToken, (string) config('app.key'));
    }

    public function verifyStatusToken(string $plainToken): bool
    {
        if ($plainToken === '' || $this->status_token_hash === '') {
            return false;
        }

        return hash_equals($this->status_token_hash, self::hashStatusToken($plainToken));
    }

    public function matchesEmail(string $email): bool
    {
        $normalized = strtolower(trim($email));

        if ($normalized === '') {
            return false;
        }

        return hash_equals(strtolower(trim($this->email)), $normalized);
    }
}
