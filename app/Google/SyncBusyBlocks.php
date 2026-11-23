<?php

namespace App\Google;

use App\Enums\TenantStatus;
use App\Models\ExternalBusyBlock;
use App\Models\GoogleConnection;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Every 10 minutes (spec §8): a connected staff member's Google busy times, from now to the
 * tenant's booking horizon, replace their stored blocks. A refused token disconnects the calendar
 * and drops its blocks, so stale busy times never keep slots closed.
 */
final class SyncBusyBlocks
{
    public function __construct(
        private readonly GoogleCalendar $calendar,
        private readonly CurrentTenant $current,
    ) {}

    /** @return int calendars synced */
    public function all(?CarbonImmutable $now = null): int
    {
        $synced = 0;
        Tenant::query()->where('status', TenantStatus::Active)->each(function (Tenant $tenant) use ($now, &$synced) {
            $this->current->run($tenant, function () use ($now, &$synced) {
                foreach (GoogleConnection::query()->where('status', 'connected')->get() as $connection) {
                    try {
                        $synced += $this->handle($connection, $now) ? 1 : 0;
                    } catch (Throwable $e) {
                        report($e); // one calendar must not stop the others
                    }
                }
            });
        });

        return $synced;
    }

    /** Inside the tenant's context. @return bool whether the blocks were refreshed */
    public function handle(GoogleConnection $connection, ?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();
        $tenant = Tenant::query()->findOrFail($connection->tenant_id);

        try {
            $busy = $this->calendar->busy($connection->refresh_token, $now, $now->addDays($tenant->booking_max_advance_days + 1));
        } catch (GoogleError $e) {
            $e->isRevoked() ? $connection->markRevoked() : $connection->update(['last_error' => mb_substr($e->getMessage(), 0, 250)]);

            return false;
        }

        DB::transaction(function () use ($connection, $busy, $now) {
            ExternalBusyBlock::query()->where('staff_member_id', $connection->staff_member_id)->delete();
            foreach ($busy as [$start, $end]) {
                ExternalBusyBlock::create(['staff_member_id' => $connection->staff_member_id, 'starts_at' => $start, 'ends_at' => $end]);
            }
            $connection->update(['last_synced_at' => $now, 'last_error' => null]);
        });

        return true;
    }
}
