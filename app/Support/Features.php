<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Setting;

/**
 * Feature flags (admin spec section 12). A flag that was never saved is on.
 */
final class Features
{
    public const FLAGS = ['hub', 'corporate', 'kids', 'talent', 'careers'];

    public static function enabled(string $flag): bool
    {
        return (bool) Setting::getValue("features.{$flag}", true);
    }

    /**
     * Reads a stored flag value already loaded by the caller.
     */
    public static function isOn(mixed $stored): bool
    {
        return $stored === null || filter_var($stored, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @return array<string, bool>
     */
    public static function all(): array
    {
        $stored = Setting::query()
            ->whereIn('key', array_map(static fn (string $flag): string => "features.{$flag}", self::FLAGS))
            ->pluck('value', 'key');
        $all = [];

        foreach (self::FLAGS as $flag) {
            $all[$flag] = self::isOn($stored->get("features.{$flag}"));
        }

        return $all;
    }
}
