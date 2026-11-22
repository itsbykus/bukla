<?php

use App\Payments\CommissionSplit;
use App\Support\Money;

it('splits ₺450 at 8% into ₺36 commission and ₺414 for the tenant', function () {
    $split = CommissionSplit::of(Money::of(45000, 'TRY'), 800);

    expect($split->charged->amount)->toBe(45000)
        ->and($split->commission->amount)->toBe(3600)
        ->and($split->toTenant->amount)->toBe(41400);
});

it('rounds the commission half up to the kuruş', function () {
    $split = CommissionSplit::of(Money::of(1999, 'TRY'), 500);

    expect($split->commission->amount)->toBe(100)
        ->and($split->toTenant->amount)->toBe(1899);
});

it('never lets commission and tenant share drift from the charge', function () {
    foreach ([0, 300, 500, 800] as $bps) {
        for ($amount = 1; $amount <= 20000; $amount += 7) {
            $split = CommissionSplit::of(Money::of($amount, 'TRY'), $bps);
            expect($split->commission->amount + $split->toTenant->amount)->toBe($amount);
        }
    }
});
