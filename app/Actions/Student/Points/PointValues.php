<?php

declare(strict_types=1);

namespace App\Actions\Student\Points;

use App\Enums\PointSource;
use App\Models\Setting;

/**
 * The points each kind of learning action is worth, from the admin-editable `points.*` settings.
 */
final class PointValues
{
    public function for(PointSource $source): int
    {
        $row = Setting::query()->where('key', $source->settingKey())->first();
        $value = $row instanceof Setting ? $row->typedValue() : $source->defaultPoints();

        return is_numeric($value) ? max(0, (int) $value) : $source->defaultPoints();
    }
}
