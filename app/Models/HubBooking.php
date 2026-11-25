<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\HubBookingStatus;
use App\Enums\HubPlan;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\HubBookingFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;

/**
 * Booking request or reservation for a TFN Hub space.
 *
 * @property string $id
 * @property string $reference
 * @property string $space_id
 * @property HubPlan $plan
 * @property int $units
 * @property int $guests
 * @property int $seats
 * @property CarbonInterface $start_date
 * @property string $start_time
 * @property CarbonInterface $end_date
 * @property string $end_time
 * @property int $unit_price_kobo
 * @property int $total_kobo
 * @property string $currency
 * @property HubBookingStatus $status
 * @property string $name
 * @property string $email
 * @property string $phone
 * @property string|null $notes
 * @property CarbonInterface|null $consent_at
 * @property string|null $consent_version
 * @property string|null $consent_ip
 * @property CarbonInterface|null $confirmed_at
 * @property string|null $confirmed_by
 * @property CarbonInterface|null $cancelled_at
 * @property CarbonInterface|null $paid_at
 * @property string|null $payment_method
 * @property string|null $paid_by
 * @property CarbonInterface|null $checked_in_at
 * @property CarbonInterface|null $completed_at
 * @property string|null $cancel_reason
 * @property string|null $created_by
 * @property CarbonInterface|null $created_at
 * @property-read HubSpace $space
 */
class HubBooking extends Model
{
    /** @use HasFactory<HubBookingFactory> */
    use HasFactory, HasUuids, Notifiable, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'reference',
        'space_id',
        'plan',
        'units',
        'guests',
        'seats',
        'start_date',
        'start_time',
        'end_date',
        'end_time',
        'unit_price_kobo',
        'total_kobo',
        'currency',
        'status',
        'name',
        'email',
        'phone',
        'notes',
        'consent_at',
        'consent_version',
        'consent_ip',
        'confirmed_at',
        'confirmed_by',
        'cancelled_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'consent_ip',
        'confirmed_by',
        'paid_by',
        'created_by',
        'cancel_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'plan' => HubPlan::class,
            'units' => 'integer',
            'guests' => 'integer',
            'seats' => 'integer',
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'unit_price_kobo' => 'integer',
            'total_kobo' => 'integer',
            'status' => HubBookingStatus::class,
            'consent_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'paid_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<HubSpace, $this>
     */
    public function space(): BelongsTo
    {
        return $this->belongsTo(HubSpace::class, 'space_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function startDateTime(string $timezone): CarbonImmutable
    {
        return CarbonImmutable::parse(
            sprintf('%s %s', $this->start_date->format('Y-m-d'), $this->start_time),
            $timezone,
        );
    }

    public function endDateTime(string $timezone): CarbonImmutable
    {
        return CarbonImmutable::parse(
            sprintf('%s %s', $this->end_date->format('Y-m-d'), $this->end_time),
            $timezone,
        );
    }
}
