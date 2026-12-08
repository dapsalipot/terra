<?php

namespace App\Support;

class PhoneNumber
{
    /** Store one shape: 09xxxxxxxxx and +639xxxxxxxxx both become 09xxxxxxxxx. */
    public static function normalise(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', $raw);

        if (str_starts_with($digits, '63') && strlen($digits) === 12) {
            return '0'.substr($digits, 2);
        }

        return $digits;
    }

    /** Read-out for a screen: "+63 917 123 4567". Anything that is not a Philippine mobile comes back as it was typed. */
    public static function pretty(?string $raw): string
    {
        $digits = self::normalise((string) $raw);

        if (preg_match('/^0(9\d{2})(\d{3})(\d{4})$/', $digits, $m)) {
            return "+63 {$m[1]} {$m[2]} {$m[3]}";
        }

        return trim((string) $raw);
    }
}
