<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Strict latitude / longitude: a plain decimal number inside the valid range.
 * Scientific notation, hex, spaces and any text are rejected (unlike PHP's is_numeric()).
 */
class Coordinate implements ValidationRule
{
    public const LAT = 'lat';
    public const LNG = 'lng';

    public function __construct(private string $axis = self::LAT)
    {
    }

    public static function lat(): self
    {
        return new self(self::LAT);
    }

    public static function lng(): self
    {
        return new self(self::LNG);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $limit = $this->axis === self::LNG ? 180 : 90;

        if (! (is_int($value) || is_float($value) || (is_string($value) && preg_match('/^-?\d{1,3}(\.\d{1,15})?$/', $value)))) {
            $fail('The :attribute must be a valid decimal ' . ($this->axis === self::LNG ? 'longitude.' : 'latitude.'));

            return;
        }

        if (! is_finite((float) $value) || abs((float) $value) > $limit) {
            $fail("The :attribute must be between -{$limit} and {$limit}.");
        }
    }
}
