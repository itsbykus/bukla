<?php

namespace App\WhatsApp;

use App\Models\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** After a tenant connects a number. Carries only the id (a queued job starts without a tenant). */
final class SyncTemplatesJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public readonly string $tenantId) {}

    public function handle(SyncTemplates $sync): void
    {
        $tenant = Tenant::query()->find($this->tenantId);
        if ($tenant !== null) {
            $sync->forTenant($tenant);
        }
    }
}
