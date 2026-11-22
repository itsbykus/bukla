<?php

namespace App\Support;

use DomainException;

final class CurrencyMismatch extends DomainException
{
    public static function between(string $a, string $b): self
    {
        return new self("Cannot combine {$a} with {$b}.");
    }
}
