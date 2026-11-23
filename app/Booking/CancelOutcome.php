<?php

namespace App\Booking;

use App\Support\Money;

/** What a cancellation did: the amount refunded (if any), whether a package session came back, and whether it was past the deadline. */
final readonly class CancelOutcome
{
    public function __construct(
        public ?Money $refunded,
        public bool $sessionReturned,
        public bool $late,
    ) {}
}
