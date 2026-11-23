<?php

namespace App\Domains;

final class SystemDnsResolver implements DnsResolver
{
    public function txt(string $name): array
    {
        $records = @dns_get_record($name, DNS_TXT);

        return array_values(array_map(fn (array $r) => (string) ($r['txt'] ?? implode('', $r['entries'] ?? [])), $records ?: []));
    }
}
