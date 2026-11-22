<?php

namespace App\Support;

/**
 * Converts admin form input like "349,00" / "4,5" to integer minor units / basis points and back.
 * Only digits with an optional "," or "." and up to 2 decimals are accepted (see PATTERN).
 */
final class DecimalInput
{
    public const PATTERN = '/^\d{1,7}([.,]\d{1,2})?$/';

    /** "349,00" → 34900 ; "4,5" → 450 (both are "× 100") */
    public static function toHundredths(string $input): int
    {
        [$whole, $fraction] = array_pad(explode(',', str_replace('.', ',', trim($input)), 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    /** 34900 → "349,00" */
    public static function money(int $minor): string
    {
        return intdiv($minor, 100).','.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }

    /** 300 → "3" ; 450 → "4,5" ; 425 → "4,25" */
    public static function percent(int $bps): string
    {
        $fraction = rtrim(str_pad((string) ($bps % 100), 2, '0', STR_PAD_LEFT), '0');

        return intdiv($bps, 100).($fraction === '' ? '' : ','.$fraction);
    }
}
