<?php

namespace App\Payments\Paytr;

use App\Support\Money;
use InvalidArgumentException;

/** PayTR writes amounts as lira text ("10,8", "450", "1234.56"); requests and our records use minor units. */
final class PaytrAmount
{
    /** Only "450", "10,8" or "1234.56": anything else (thousands separators, empty, text) is refused. */
    public static function toMinor(string $lira): int
    {
        if (! preg_match('/^(\d+)(?:[.,](\d{1,2}))?$/', trim($lira), $m)) {
            throw new InvalidArgumentException("Unreadable PayTR amount: {$lira}");
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }

    /** "11.97": the refund API wants lira with a dot and two decimals. */
    public static function toTl(Money $money): string
    {
        return sprintf('%d.%02d', intdiv($money->amount, 100), $money->amount % 100);
    }
}
