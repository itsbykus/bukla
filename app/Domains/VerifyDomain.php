<?php

namespace App\Domains;

use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Tenancy\CurrentTenant;
use App\Tenancy\Rls;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Ownership check (spec §13): the TXT record _bukla.{domain} must hold "bukla-dogrulama={token}". */
final class VerifyDomain
{
    /** Daily re-checks a verified domain may miss (DNS hiccups) before it stops being served. */
    public const MAX_FAILED_CHECKS = 3;

    public function __construct(private readonly DnsResolver $dns) {}

    /** @throws UniqueConstraintViolationException when another business verified the same name first */
    public function handle(TenantDomain $domain): bool
    {
        $found = in_array($domain->txtValue(), array_map('trim', $this->dns->txt($domain->txtName())), true);
        $failed = $found ? 0 : $domain->failed_checks + 1;
        $verifiedAt = match (true) {
            $found => $domain->verified_at ?? now(),
            $failed < self::MAX_FAILED_CHECKS => $domain->verified_at,
            default => null,
        };

        // Own savepoint: a name taken meanwhile must not poison the caller's transaction.
        DB::transaction(fn () => $domain->forceFill(['last_checked_at' => now(), 'failed_checks' => $failed, 'verified_at' => $verifiedAt])->save());

        return $found;
    }

    /** Daily: a verified domain whose record is gone (sold, moved) stops being served. */
    public function recheckAll(): void
    {
        $tenantIds = Rls::bypass(fn () => DB::table('tenant_domains')->whereNotNull('verified_at')->pluck('tenant_id'));
        // Every status: a suspended business's verified name still blocks everyone else.
        Tenant::query()->whereKey($tenantIds)->each(function (Tenant $tenant) {
            app(CurrentTenant::class)->run($tenant, function () {
                try {
                    $domain = TenantDomain::query()->first();
                    $domain && $this->handle($domain);
                } catch (Throwable $e) {
                    report($e); // one domain must not stop the others
                }
            });
        });
    }
}
