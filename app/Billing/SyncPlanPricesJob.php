<?php

namespace App\Billing;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Queued after a superadmin edits a plan, so the provider gets the new prices. */
final class SyncPlanPricesJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $backoff = 60;

    public function handle(SyncPlanPrices $sync): void
    {
        $sync->handle();
    }
}
