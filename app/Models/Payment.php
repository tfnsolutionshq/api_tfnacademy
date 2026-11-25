<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Payment record for an application (online gateway or bank transfer).
 *
 * @property string $id
 * @property string $reference
 * @property string $application_id
 * @property PaymentMethod $method
 * @property PaymentStatus $status
 * @property int $fee_kobo
 * @property int $discount_kobo
 * @property int $amount_due_kobo
 * @property string|null $promo_code_id
 * @property string $currency
 * @property string|null $narration
 * @property CarbonInterface|null $expires_at
 * @property CarbonInterface|null $paid_at
 * @property string|null $gateway
 * @property string|null $gateway_reference
 * @property array<string, mixed>|null $gateway_payload
 * @property string|null $receipt_path
 * @property string|null $confirmed_by
 * @property string|null $collected_by
 * @property string|null $note
 * @property int|null $base_fee_kobo
 * @property list<array{type: string, label: string, code: string|null, percent: int|null, amount_kobo: int}>|null $discount_lines
 * @property CarbonInterface|null $created_at
 */
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'reference',
        'application_id',
        'method',
        'status',
        'fee_kobo',
        'discount_kobo',
        'amount_due_kobo',
        'promo_code_id',
        'currency',
        'narration',
        'expires_at',
        'paid_at',
        'gateway',
        'gateway_reference',
        'gateway_payload',
        'receipt_path',
        'confirmed_by',
        'collected_by',
        'note',
        'base_fee_kobo',
        'discount_lines',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'gateway_payload',
        'receipt_path',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'fee_kobo' => 'integer',
            'discount_kobo' => 'integer',
            'amount_due_kobo' => 'integer',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'gateway_payload' => 'encrypted:array',
            'base_fee_kobo' => 'integer',
            'discount_lines' => 'array',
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
     * @return BelongsTo<PromoCode, $this>
     */
    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function collectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    /**
     * @return HasMany<PaymentEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class);
    }

    /**
     * @return HasOne<PromoRedemption, $this>
     */
    public function promoRedemption(): HasOne
    {
        return $this->hasOne(PromoRedemption::class);
    }

    /**
     * @return HasOne<SeatReservation, $this>
     */
    public function seatReservation(): HasOne
    {
        return $this->hasOne(SeatReservation::class);
    }

    public function isWindowExpired(?CarbonInterface $at = null): bool
    {
        if ($this->expires_at === null) {
            return false;
        }

        $now = $at ?? CarbonImmutable::now('UTC');

        return $this->expires_at->lte($now);
    }

    public function secondsRemaining(?CarbonInterface $at = null): int
    {
        if ($this->expires_at === null) {
            return 0;
        }

        $now = $at ?? CarbonImmutable::now('UTC');

        return max(0, (int) $now->diffInSeconds($this->expires_at, false));
    }
}
