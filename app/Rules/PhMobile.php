<?php

namespace App\Rules;

use App\Support\PhoneNumber;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A Philippine mobile number, written any way people write it: +63 917 123 4567, 63917…, 0917 123 4567, 917 123 4567.
 * It checks the digits only, so spaces, dashes and brackets are fine. PhoneNumber::normalise() stores it as 09xxxxxxxxx.
 */
class PhMobile implements ValidationRule
{
    public const EXAMPLE = '+63 917 123 4567';

    public static function valid(string $raw): bool
    {
        $digits = PhoneNumber::normalise($raw);

        // normalise() turns 63917… into 0917…; a bare 917… (10 digits) is the same number without its prefix.
        return (bool) preg_match('/^0?9\d{9}$/', $digits);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::valid($value)) {
            $fail('Use a Philippine mobile number, like '.self::EXAMPLE.'.');
        }
    }
}
