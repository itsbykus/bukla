<?php

namespace App\Invoicing;

use RuntimeException;

/** The invoicing provider refused or could not be reached. disconnects = the tenant must connect again. */
final class InvoiceError extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $providerCode = 'unknown',
        public readonly bool $disconnects = false,
        public readonly bool $retryable = false,
    ) {
        parent::__construct($message);
    }
}
