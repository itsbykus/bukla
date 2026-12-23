<?php

use App\Billing\EnforceSubscriptions;
use App\Billing\SyncPlanPrices;
use App\Domains\VerifyDomain;
use App\Google\SyncBusyBlocks;
use App\Memberships\SendRenewalReminders;
use App\Messaging\SendDueReminders;
use App\Payments\ApproveDuePayouts;
use App\Payments\ReconcilePendingOrders;
use App\Payments\ReleaseExpiredHolds;
use App\Tenancy\Rls;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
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
// Custom domains (security review 2026-12-23): a domain whose TXT record is gone stops being served.
Schedule::call(fn () => app(VerifyDomain::class)->recheckAll())
    ->name('recheck-domains')->dailyAt('05:00')->timezone('Europe/Istanbul')->withoutOverlapping();
// Memberships (Faz 7): one renewal link before a month ends.
Schedule::call(fn () => app(SendRenewalReminders::class)->handle())
    ->name('send-renewal-reminders')->dailyAt('09:00')->timezone('Europe/Istanbul')->withoutOverlapping();
// WhatsApp (Faz 5): runs as often as its window is long, so every appointment is reminded once.
Schedule::call(fn () => app(SendDueReminders::class)->handle())
    ->name('send-due-reminders')->everyTenMinutes()->withoutOverlapping();

// Retention (spec §14, Faz 8): config('legal.retention'). Runs with no tenant, so across all of them.
Artisan::command('bukla:prune', function () {
    $months = config('legal.retention');
    $deleted = Rls::bypass(fn () => [
        DB::table('customer_messages')->where('created_at', '<', now()->subMonths($months['messages_months']))->delete(),
        DB::table('notifications')->where('created_at', '<', now()->subMonths($months['notifications_months']))->delete(),
        DB::table('ai_messages')->where('created_at', '<', now()->subMonths($months['messages_months']))->delete(), // Faz 10 assistant
        // A conversation keeps the customer's phone: once its messages are gone and it is quiet, it goes too.
        DB::table('ai_conversations')->where('updated_at', '<', now()->subMonths($months['messages_months']))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('ai_messages')->whereColumn('ai_messages.ai_conversation_id', 'ai_conversations.id'))
            ->delete(),
    ]);
    $this->info("Pruned {$deleted[0]} messages, {$deleted[1]} notifications, {$deleted[2]} assistant messages, {$deleted[3]} assistant conversations.");
})->purpose('Delete customer messages and notifications past their retention period');
Schedule::command('bukla:prune')->name('prune-retention')->dailyAt('04:00')->timezone('Europe/Istanbul')->withoutOverlapping();

Artisan::command('bukla:billing-sync', function (SyncPlanPrices $sync) {
    $this->info('Pricing plans created: '.$sync->handle());
})->purpose('Create provider pricing plans for the current package prices');
