<?php

use Carbon\Carbon;
use Carbon\CarbonImmutable;

it('formats a day and time per locale', function () {
    $at = CarbonImmutable::parse('2026-11-25 14:30');

    expect($at->locale('tr')->localFormat('day').' '.$at->locale('tr')->localFormat('time'))->toBe('25 Kasım Çarşamba 14.30')
        ->and($at->locale('en')->localFormat('day').' '.$at->locale('en')->localFormat('time'))->toBe('Wednesday 25 November 14:30')
        ->and(Carbon::parse('2026-11-25')->locale('en')->localFormat('full_date'))->toBe('Wednesday 25 November 2026');
});
