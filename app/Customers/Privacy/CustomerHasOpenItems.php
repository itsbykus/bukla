<?php

namespace App\Customers\Privacy;

use RuntimeException;

/** Erasure would lose something still owed to the customer: an upcoming appointment or sessions left. */
final class CustomerHasOpenItems extends RuntimeException
{
    /** @param  list<'future_appointments'|'active_package'>  $reasons */
    public function __construct(private readonly array $reasons)
    {
        parent::__construct('Customer has open items: '.implode(', ', $reasons));
    }

    /** @return list<'future_appointments'|'active_package'> */
    public function reasons(): array
    {
        return $this->reasons;
    }
}
