<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PromoCodeType;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\PromoCodeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Discount promo code supporting percentage or flat kobo reductions.
 *
 * @property string $id
 * @property string $code
 * @property string $kind
 * @property string|null $bound_email
 * @property string|null $application_id
 * @property PromoCodeType $type
 * @property int $value
 * @property string|null $label
 * @property CarbonInterface|null $starts_at
 * @property CarbonInterface|null $expires_at
 * @property int|null $max_redemptions
 * @property int $redemptions_count
 * @property bool $is_active
 * @property CarbonInterface|null $created_at
 */
class PromoCode extends Model
{
    /** @use HasFactory<PromoCodeFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    public const KIND_CAMPAIGN = 'campaign';

    public const KIND_SCHOLARSHIP = 'scholarship';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'kind',
        'bound_email',
        'application_id',
        'type',
        'value',
        'label',
        'starts_at',
        'expires_at',
        'max_redemptions',
        'redemptions_count',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PromoCodeType::class,
            'value' => 'integer',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'max_redemptions' => 'integer',
            'redemptions_count' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (PromoCode $promoCode): void {
            $promoCode->code = self::normalizeCode($promoCode->code);
        });
    }

    public static function normalizeCode(string $code): string
    {
        return strtoupper(trim($code));
    }

    /**
     * @param  Builder<PromoCode>  $query
     * @return Builder<PromoCode>
     */
    public function scopeByCode(Builder $query, string $code): Builder
    {
        return $query->whereRaw('UPPER(code) = ?', [self::normalizeCode($code)]);
    }

    /**
     * @return HasMany<PromoRedemption, $this>
     */
    public function redemptions(): HasMany
    {
        return $this->hasMany(PromoRedemption::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function isScholarship(): bool
    {
        return $this->kind === self::KIND_SCHOLARSHIP;
    }

    /**
     * A scholarship code belongs to one applicant: same application and same email.
     */
    public function belongsToApplicant(Application $application): bool
    {
        return $this->application_id === $application->id
            && $this->bound_email !== null
            && $application->matchesEmail($this->bound_email);
    }

    public function isValidAt(?CarbonInterface $at = null, bool $checkLimit = true): bool
    {
        $now = $at ?? CarbonImmutable::now('UTC');

        if (! $this->is_active) {
            return false;
        }

        if ($this->starts_at !== null && $now->lt($this->starts_at)) {
            return false;
        }

        if ($this->expires_at !== null && $now->gte($this->expires_at)) {
            return false;
        }

        if ($checkLimit && $this->max_redemptions !== null && $this->redemptions_count >= $this->max_redemptions) {
            return false;
        }

        return true;
    }
}
