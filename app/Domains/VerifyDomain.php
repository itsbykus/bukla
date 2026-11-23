<?php

namespace App\Domains;

use App\Models\TenantDomain;

/** Ownership check (spec §13): the TXT record _bukla.{domain} must hold "bukla-dogrulama={token}". */
final class VerifyDomain
{
    public function __construct(private readonly DnsResolver $dns) {}

    public function handle(TenantDomain $domain): bool
    {
        $found = in_array($domain->txtValue(), array_map('trim', $this->dns->txt($domain->txtName())), true);
        $domain->forceFill(['last_checked_at' => now(), 'verified_at' => $found ? ($domain->verified_at ?? now()) : null])->save();

        return $found;
    }
}
