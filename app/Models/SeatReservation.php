<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SeatReservationStatus;
use Carbon\CarbonInterface;
use Database\Factories\SeatReservationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tracks held, converted, or released cohort seats linked to an application and payment.
 *
 * @property string $id
 * @property string $cohort_id
 * @property string $application_id
 * @property string|null $payment_id
 * @property SeatReservationStatus $status
 * @property CarbonInterface|null $expires_at
 * @property CarbonInterface|null $converted_at
 * @property CarbonInterface|null $released_at
 */
class SeatReservation extends Model
{
    /** @use HasFactory<SeatReservationFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'cohort_id',
        'application_id',
        'payment_id',
        'status',
        'expires_at',
        'converted_at',
        'released_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SeatReservationStatus::class,
            'expires_at' => 'datetime',
            'converted_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Cohort, $this>
     */
    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class);
    }

    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
