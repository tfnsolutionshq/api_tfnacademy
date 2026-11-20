<?php

declare(strict_types=1);

namespace App\Enums;

enum HubPlan: string
{
    case Hourly = 'hourly';
    case Daily = 'daily';
    case Monthly = 'monthly';
    case Annual = 'annual';

    public function label(): string
    {
        return match ($this) {
            self::Hourly => 'Hourly',
            self::Daily => 'Daily',
            self::Monthly => 'Monthly',
            self::Annual => 'Annually',
        };
    }

    public function unit(): string
    {
        return match ($this) {
            self::Hourly => 'hour',
            self::Daily => 'day',
            self::Monthly => 'month',
            self::Annual => 'year',
        };
    }

    public function defaultMaxUnits(): int
    {
        return match ($this) {
            self::Hourly => 10,
            self::Daily => 30,
            self::Monthly => 12,
            self::Annual => 5,
        };
    }
}
