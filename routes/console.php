<?php

use App\Payments\ReleaseExpiredHolds;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Payments (Faz 3)
Schedule::call(fn () => app(ReleaseExpiredHolds::class)->handle())
    ->name('release-expired-holds')->everyMinute()->withoutOverlapping();
