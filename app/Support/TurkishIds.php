<?php

namespace App\Support;

/** Checksums for Turkish identity numbers (TCKN), tax numbers (VKN) and TR IBANs. */
final class TurkishIds
{
    public static function isValidTckn(string $value): bool
    {
        if (preg_match('/^[1-9]\d{10}$/', $value) !== 1) {
            return false;
        }

        $d = array_map('intval', str_split($value));
        $odd = $d[0] + $d[2] + $d[4] + $d[6] + $d[8];
        $even = $d[1] + $d[3] + $d[5] + $d[7];

        return (($odd * 7 - $even) % 10 + 10) % 10 === $d[9]
            && array_sum(array_slice($d, 0, 10)) % 10 === $d[10];
    }

    public static function isValidVkn(string $value): bool
    {
        if (preg_match('/^\d{10}$/', $value) !== 1) {
            return false;
        }

        $d = array_map('intval', str_split($value));
        $sum = 0;
        for ($i = 0; $i < 9; $i++) {
            $t = ($d[$i] + 9 - $i) % 10;
            $v = ($t * 2 ** (9 - $i)) % 9;
            $sum += ($t !== 0 && $v === 0) ? 9 : $v;
        }

        return (10 - $sum % 10) % 10 === $d[9];
    }

    /** TR + 24 digits, ISO 13616 mod-97 check. */
    public static function isValidIban(string $value): bool
    {
        if (preg_match('/^TR\d{24}$/', $value) !== 1) {
            return false;
        }

        $rearranged = substr($value, 4).'2927'.substr($value, 2, 2); // "TR" → 29 27
        $remainder = 0;
        foreach (str_split($rearranged) as $digit) {
            $remainder = ($remainder * 10 + (int) $digit) % 97;
        }

        return $remainder === 1;
    }

    /** Removes spaces and upper-cases ("tr33 0006 …" → "TR330006…"). */
    public static function compactIban(?string $value): ?string
    {
        return $value === null ? null : strtoupper(preg_replace('/\s+/', '', $value));
    }
}
