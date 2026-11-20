<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SettingType;
use Database\Factories\SettingFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Key-value platform setting with typed casting and public visibility flag.
 *
 * @property SettingType $type
 */
class Setting extends Model
{
    /** @use HasFactory<SettingFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'key',
        'value',
        'type',
        'is_public',
        'description',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => SettingType::class,
            'is_public' => 'boolean',
        ];
    }

    /**
     * @param  Builder<Setting>  $query
     * @return Builder<Setting>
     */
    public function scopePublic(Builder $query): Builder
    {
        return $query->where('is_public', true);
    }

    public function typedValue(): mixed
    {
        if ($this->value === null) {
            return null;
        }

        return match ($this->type) {
            SettingType::Integer => (int) $this->value,
            SettingType::Boolean => filter_var($this->value, FILTER_VALIDATE_BOOLEAN),
            SettingType::Json => json_decode($this->value, true),
            SettingType::String => $this->value,
        };
    }

    public static function getValue(string $key, mixed $default = null): mixed
    {
        $setting = static::query()->where('key', $key)->first();

        if ($setting === null) {
            return $default;
        }

        return $setting->typedValue() ?? $default;
    }

    public static function courseFeeKobo(): int
    {
        $value = static::getValue('course_fee_kobo');

        if ($value !== null) {
            return (int) $value;
        }

        return (int) config('tfn.course_fee_kobo', 15_000_000);
    }

    public static function currency(): string
    {
        $value = static::getValue('currency');

        if (is_string($value) && $value !== '') {
            return $value;
        }

        return (string) config('tfn.currency', 'NGN');
    }

    public static function paymentWindowMinutes(): int
    {
        $value = static::getValue('payment_window_minutes');

        if ($value !== null && (int) $value > 0) {
            return (int) $value;
        }

        return max(1, (int) config('tfn.payment_window_minutes', 30));
    }

    /**
     * @return array{bank_name: string, account_name: string, account_number: string}
     */
    public static function bankDetails(): array
    {
        $bankName = static::getValue('bank_name');
        $accountName = static::getValue('bank_account_name');
        $accountNumber = static::getValue('bank_account_number');

        return [
            'bank_name' => is_string($bankName) && $bankName !== ''
                ? $bankName
                : (string) (config('tfn.bank.name') ?? ''),
            'account_name' => is_string($accountName) && $accountName !== ''
                ? $accountName
                : (string) (config('tfn.bank.account_name') ?? ''),
            'account_number' => is_string($accountNumber) && $accountNumber !== ''
                ? $accountNumber
                : (string) (config('tfn.bank.account_number') ?? ''),
        ];
    }

    public static function hubAddress(): string
    {
        $value = static::getValue('hub_address');

        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }

        return 'Awka, Nigeria';
    }
}
