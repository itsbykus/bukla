<?php

namespace App\Booking;

use RuntimeException;

/** The appointment can no longer be cancelled or moved: status | started | too_late | reschedule_limit. */
final class CancellationNotAllowed extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct("Not allowed: {$reason}");
    }
}
