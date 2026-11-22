<?php

namespace App\Support;

/**
 * Minimal phone normalizer to E.164 (no external dependency).
 * Turkish numbers are validated (10 national digits starting 2–5); other countries
 * must be written with "+" or "00" and are only length-checked (8–15 digits).
 */
final class PhoneNumber
{
    public static function normalize(string $input, string $country = 'TR'): ?string
    {
        $trimmed = trim($input);
        if ($trimmed === '') {
            return null;
        }

        $international = str_starts_with($trimmed, '+');
        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
            $international = true;
        }

        if ($international) {
            if (str_starts_with($digits, '90')) {
                return self::turkish(substr($digits, 2));
            }

            return strlen($digits) >= 8 && strlen($digits) <= 15 ? '+'.$digits : null;
        }

        // National format; only Turkey is supported as a default country for now.
        return match (true) {
            strlen($digits) === 12 && str_starts_with($digits, '90') => self::turkish(substr($digits, 2)),
            strlen($digits) === 11 && $digits[0] === '0' => self::turkish(substr($digits, 1)),
            strlen($digits) === 10 => self::turkish($digits),
            default => null,
        };
    }

    private static function turkish(string $national): ?string
    {
        return preg_match('/^[2-5]\d{9}$/', $national) === 1 ? '+90'.$national : null;
    }
}
