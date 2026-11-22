<?php

namespace App\Payments;

use RuntimeException;
use Throwable;

/** The provider refused or could not be reached. retryable = trying again later may work. */
class PaymentProviderError extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $providerCode = 'unknown',
        public readonly bool $retryable = false,
        ?Throwable $previous = null,
        /** The provider's decoded answer, when there was one. */
        public readonly array $payload = [],
    ) {
        parent::__construct($message, 0, $previous);
    }
}
