<?php

use App\Support\CurrencyMismatch;
use App\Support\Money;

it('formats TRY for Turkish locale', function () {
    expect(Money::of(123456, 'TRY')->format('tr'))->toBe('₺1.234,56');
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
