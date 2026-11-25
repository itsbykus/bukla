<?php

namespace App\Payments\Paytr;

use App\Support\Money;

/** PayTR writes amounts as lira text ("10,8", "450", "1234.56"); requests and our records use minor units. */
final class PaytrAmount
{
    public static function toMinor(string $lira): int
    {
        [$whole, $fraction] = array_pad(explode('.', str_replace(',', '.', trim($lira)), 2), 2, '');

        return (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    /** "11.97": the refund API wants lira with a dot and two decimals. */
    public static function toTl(Money $money): string
    {
        return sprintf('%d.%02d', intdiv($money->amount, 100), $money->amount % 100);
    }
}
