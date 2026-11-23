<?php

namespace App\Domains;

/** Tests: TXT records set by hand. */
final class FakeDnsResolver implements DnsResolver
{
    /** @var array<string, list<string>> */
    private array $records = [];

    /** @param list<string> $values */
    public function set(string $name, array $values): void
    {
        $this->records[strtolower($name)] = $values;
    }

    public function txt(string $name): array
    {
        return $this->records[strtolower($name)] ?? [];
    }
}
