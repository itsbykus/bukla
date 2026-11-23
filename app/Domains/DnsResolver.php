<?php

namespace App\Domains;

interface DnsResolver
{
    /** @return list<string> the TXT values published at $name (empty when none or the lookup fails) */
    public function txt(string $name): array;
}
