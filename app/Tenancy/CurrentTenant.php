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

    /** @var list<Tenant|null> */
    private array $suspended = [];

    /**
     * Park the current context (e.g. before a queued job runs) so the job starts clean.
     */
    public function suspend(): void
    {
        $this->suspended[] = $this->tenant;
        $this->clear();
    }

    /**
     * Restore the context parked by the matching suspend().
     */
    public function resume(): void
    {
        if ($this->suspended === []) {
            $this->clear();

            return;
        }

        $previous = array_pop($this->suspended);
        $previous ? $this->set($previous) : $this->clear();
    }

    private function writeSetting(string $value): void
    {
        DB::select("select set_config('app.tenant_id', ?, false)", [$value]);
    }
}
