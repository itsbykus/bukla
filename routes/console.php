<?php

use App\Payments\ApproveDuePayouts;
use App\Payments\ReconcilePendingOrders;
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
Schedule::call(fn () => app(ReconcilePendingOrders::class)->handle())
    ->name('reconcile-pending-orders')->everyFiveMinutes()->withoutOverlapping();
Schedule::call(fn () => app(ApproveDuePayouts::class)->handle())
    ->name('approve-due-payouts')->hourly()->withoutOverlapping();
