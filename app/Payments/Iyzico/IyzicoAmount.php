<?php

namespace App\Payments\Iyzico;

use InvalidArgumentException;

/** iyzico sends and expects decimal amounts ("450.00"); we keep kuruş. No floats in between. */
final class IyzicoAmount
{
    public static function fromMinor(int $minor): string
    {
        if ($minor < 0) {
            throw new InvalidArgumentException('Amounts cannot be negative.');
        }

        return intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Accepts "450", "450.0", "450.00" and JSON numbers (iyzico responses use numbers). */
    public static function toMinor(string|int|float $amount): int
    {
        // A JSON number like 13.05 must keep its two decimals exactly: format it, never multiply.
        $text = is_float($amount) ? rtrim(rtrim(number_format($amount, 6, '.', ''), '0'), '.') : (string) $amount;

        if (preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $text, $m) !== 1) {
            throw new InvalidArgumentException("Not an iyzico amount: {$text}");
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }
}
