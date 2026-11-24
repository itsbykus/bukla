<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * The tenant the current request/job acts for. Mirrors the id into the
 * PostgreSQL session setting `app.tenant_id`, which the RLS policies read.
 */
final class CurrentTenant
{
    private ?Tenant $tenant = null;

    public function set(Tenant $tenant): void
    {
        $this->tenant = $tenant;
        $this->writeSetting($tenant->getKey());
    }

    public function get(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?string
    {
        return $this->tenant?->getKey();
    }

    public function clear(): void
    {
        $this->tenant = null;
        $this->writeSetting('');
    }

    public function run(Tenant $tenant, Closure $callback): mixed
    {
        $previous = $this->tenant;
        $this->set($tenant);

        try {
            return $callback();
        } finally {
            $previous ? $this->set($previous) : $this->clear();
        }
    }

    /** @var list<array{tenant: Tenant|null, bypass: bool}> */
    private array $suspended = [];

    /**
     * Park the current context (tenant and RLS bypass) before a queued job runs,
     * so the job starts with neither.
     */
    public function suspend(): void
    {
        $this->suspended[] = ['tenant' => $this->tenant, 'bypass' => Rls::isBypassed()];
        $this->clear();
        Rls::setBypass(false);
    }

    /**
     * Restore the context parked by the matching suspend(); with nothing parked, reset to empty.
     */
    public function resume(): void
    {
        $previous = array_pop($this->suspended) ?? ['tenant' => null, 'bypass' => false];

        $previous['tenant'] ? $this->set($previous['tenant']) : $this->clear();
        Rls::setBypass($previous['bypass']);
    }

    /**
     * Drop tenant and bypass entirely (worker loop between jobs).
     */
    public function reset(): void
    {
        $this->suspended = [];
        $this->clear();
        Rls::setBypass(false);
    }

    /**
     * Rewrite app.tenant_id from the PHP side, after a rollback (to a savepoint too) undid a
     * set() made inside it. The bypass flag needs nothing: it lives only in the database.
     */
    public function resync(): void
    {
        try {
            $this->writeSetting($this->id() ?? '');
        } catch (\Throwable) {
            // A dead connection: the next one starts with no tenant at all, which fails closed.
        }
    }

    private function writeSetting(string $value): void
    {
        DB::select("select set_config('app.tenant_id', ?, false)", [$value]);
    }
}
