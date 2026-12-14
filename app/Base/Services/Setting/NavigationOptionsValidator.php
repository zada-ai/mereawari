<?php

namespace App\Base\Services\Setting;

use App\Base\Constants\Setting\Settings;

/**
 * Enforces that at least one driver navigation option (In-App Navigation,
 * Google Maps, Waze) stays enabled. Pure value logic, deliberately kept free
 * of Eloquent/HTTP so it can be unit tested without a database.
 */
class NavigationOptionsValidator
{
    public static function keys(): array
    {
        return Settings::NAVIGATION_OPTION_KEYS;
    }

    /**
     * A setting is enabled unless its stored value is the string/int '0'.
     * A missing/null value (key not seeded yet) is treated as enabled, so
     * existing installs default to today's behavior rather than locking
     * drivers out of navigation entirely.
     */
    public static function isEnabled($value): bool
    {
        return $value !== '0' && $value !== 0;
    }

    /**
     * @param  array<string, mixed>  $currentValuesByKey  current values keyed by setting name
     */
    public static function countEnabled(array $currentValuesByKey): int
    {
        $count = 0;
        foreach (self::keys() as $key) {
            if (self::isEnabled($currentValuesByKey[$key] ?? null)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Whether applying $newValue to $changingKey would leave zero navigation
     * options enabled. Always false for a non-navigation key.
     *
     * @param  array<string, mixed>  $currentValuesByKey
     */
    public static function wouldDisableAllOptions(array $currentValuesByKey, string $changingKey, $newValue): bool
    {
        if (!in_array($changingKey, self::keys(), true)) {
            return false;
        }

        $projected = $currentValuesByKey;
        $projected[$changingKey] = $newValue;

        return self::countEnabled($projected) === 0;
    }

    /**
     * Whether a full settings payload (e.g. the customization-settings form
     * submit) would leave zero navigation options enabled. Values for
     * navigation keys not present in $incomingValuesByKey fall back to
     * $currentValuesByKey.
     *
     * @param  array<string, mixed>  $currentValuesByKey
     * @param  array<string, mixed>  $incomingValuesByKey
     */
    public static function wouldPayloadDisableAllOptions(array $currentValuesByKey, array $incomingValuesByKey): bool
    {
        $projected = array_merge($currentValuesByKey, $incomingValuesByKey);

        return self::countEnabled($projected) === 0;
    }
}
