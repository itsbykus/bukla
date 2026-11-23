<?php

use App\Billing\EnforceSubscriptions;
use App\Billing\SyncPlanPrices;
use App\Google\SyncBusyBlocks;
use App\Memberships\SendRenewalReminders;
use App\Messaging\SendDueReminders;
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
Schedule::call(fn () => app(EnforceSubscriptions::class)->handle())
    ->name('enforce-subscriptions')->dailyAt('09:00')->timezone('Europe/Istanbul')->withoutOverlapping();

// Google Calendar (Faz 7): busy times of connected staff calendars.
Schedule::call(fn () => app(SyncBusyBlocks::class)->all())
    ->name('sync-google-busy')->everyTenMinutes()->withoutOverlapping();
// Memberships (Faz 7): one renewal link before a month ends.
Schedule::call(fn () => app(SendRenewalReminders::class)->handle())
    ->name('send-renewal-reminders')->dailyAt('09:00')->timezone('Europe/Istanbul')->withoutOverlapping();
// WhatsApp (Faz 5): runs as often as its window is long, so every appointment is reminded once.
Schedule::call(fn () => app(SendDueReminders::class)->handle())
    ->name('send-due-reminders')->everyTenMinutes()->withoutOverlapping();

Artisan::command('bukla:billing-sync', function (SyncPlanPrices $sync) {
    $this->info('Pricing plans created: '.$sync->handle());
})->purpose('Create provider pricing plans for the current package prices');
