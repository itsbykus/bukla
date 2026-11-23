<?php

namespace App\Google;

use RuntimeException;

final class GoogleError extends RuntimeException
{
    public function __construct(string $message, private readonly bool $revoked = false)
    {
        parent::__construct($message);
    }

    /** The refresh token no longer works (access withdrawn, password changed): the connection is gone. */
    public function isRevoked(): bool
    {
        return $this->revoked;
    }
}
