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

    public function equals(Money $other): bool
    {
        return $this->amount === $other->amount && $this->currency === $other->currency;
    }

    public function isZero(): bool
    {
        return $this->amount === 0;
    }

    /**
     * Turkish follows the Bukla style: symbol first, no space, and no ",00" on whole amounts
     * ("₺450", "₺1.234,56"). Other locales use their own ICU currency pattern.
     */
    public function format(string $locale): string
    {
        if (! str_starts_with(strtolower($locale), 'tr')) {
            return (new NumberFormatter($locale, NumberFormatter::CURRENCY))->formatCurrency($this->amount / 100, $this->currency);
        }

        $number = new NumberFormatter($locale, NumberFormatter::DECIMAL);
        $digits = $this->amount % 100 === 0 ? 0 : 2;
        $number->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, $digits);
        $number->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $digits);

        $symbol = (new NumberFormatter("{$locale}@currency={$this->currency}", NumberFormatter::CURRENCY))
            ->getSymbol(NumberFormatter::CURRENCY_SYMBOL);

        return $symbol.$number->format($this->amount / 100);
    }

    private function assertSameCurrency(Money $other): void
    {
        if ($other->currency !== $this->currency) {
            throw CurrencyMismatch::between($this->currency, $other->currency);
        }
    }
}
