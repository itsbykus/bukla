<?php

namespace App\Support;

use InvalidArgumentException;
use NumberFormatter;

/**
 * Amount in the currency's minor unit (kuruş for TRY). Never a float.
 */
final readonly class Money
{
    private function __construct(
        public int $amount,
        public string $currency,
    ) {}

    public static function of(int $amount, string $currency): self
    {
        if ($amount < 0) {
            throw new InvalidArgumentException('Money amount cannot be negative.');
        }

        return new self($amount, strtoupper($currency));
    }

    public function add(Money $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amount + $other->amount, $this->currency);
    }

    public function subtract(Money $other): self
    {
        $this->assertSameCurrency($other);

        return self::of($this->amount - $other->amount, $this->currency);
    }

    /**
     * Share expressed in basis points (800 = 8%), rounded half up in integer arithmetic.
     */
    public function percentage(int $bps): self
    {
        if ($bps < 0) {
            throw new InvalidArgumentException('Basis points cannot be negative.');
        }

        return new self(intdiv($this->amount * $bps + 5000, 10000), $this->currency);
    }

    public function isZero(): bool
    {
        return $this->amount === 0;
    }

    public function format(string $locale): string
    {
        $formatter = new NumberFormatter($locale, NumberFormatter::CURRENCY);

        return $formatter->formatCurrency($this->amount / 100, $this->currency);
    }

    private function assertSameCurrency(Money $other): void
    {
        if ($other->currency !== $this->currency) {
            throw CurrencyMismatch::between($this->currency, $other->currency);
        }
    }
}
