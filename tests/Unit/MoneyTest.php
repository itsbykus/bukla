<?php

use App\Support\CurrencyMismatch;
use App\Support\Money;

// Brand (docs/brand/MARKA-KITABI.md, user decision 2026-11-22): "₺450", symbol first, no space;
// no ",00" for whole amounts.
it('formats TRY the Bukla way for Turkish', function () {
    expect(Money::of(123456, 'TRY')->format('tr'))->toBe('₺1.234,56')
        ->and(Money::of(45000, 'TRY')->format('tr'))->toBe('₺450')
        ->and(Money::of(240000, 'TRY')->format('tr'))->toBe('₺2.400')
        ->and(Money::of(5, 'TRY')->format('tr'))->toBe('₺0,05');
});

it('puts other currencies\' symbols first too in Turkish', function () {
    expect(Money::of(9900, 'EUR')->format('tr'))->toBe('€99');
});

it('uses the Bukla style in English too', function () {
    expect(Money::of(45000, 'TRY')->format('en'))->toBe('₺450')
        ->and(Money::of(123456, 'TRY')->format('en'))->toBe('₺1,234.56')
        ->and(Money::of(9900, 'EUR')->format('en'))->toBe('€99');
});

it('takes a basis-point share rounding half up', function () {
    expect(Money::of(999, 'TRY')->percentage(800)->amount)->toBe(80);   // 79.92
    expect(Money::of(1006, 'TRY')->percentage(500)->amount)->toBe(50);  // 50.30
    expect(Money::of(1010, 'TRY')->percentage(500)->amount)->toBe(51);  // 50.50
});

it('commission and net always sum to gross', function () {
    foreach ([1, 7, 999, 12345, 100001] as $gross) {
        foreach ([800, 500, 300, 0] as $bps) {
            $g = Money::of($gross, 'TRY');
            $c = $g->percentage($bps);
            expect($c->add($g->subtract($c))->amount)->toBe($gross);
        }
    }
});

it('refuses to mix currencies', function () {
    Money::of(1, 'TRY')->add(Money::of(1, 'EUR'));
})->throws(CurrencyMismatch::class);

it('rejects negative amounts', function () {
    Money::of(-1, 'TRY');
})->throws(InvalidArgumentException::class);

it('knows when it is zero', function () {
    expect(Money::of(0, 'TRY')->isZero())->toBeTrue()
        ->and(Money::of(1, 'TRY')->isZero())->toBeFalse();
});

it('compares amount and currency for equality', function () {
    expect(Money::of(45000, 'TRY')->equals(Money::of(45000, 'TRY')))->toBeTrue()
        ->and(Money::of(45000, 'TRY')->equals(Money::of(45001, 'TRY')))->toBeFalse()
        ->and(Money::of(45000, 'TRY')->equals(Money::of(45000, 'EUR')))->toBeFalse();
});
