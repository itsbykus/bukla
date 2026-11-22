<?php

namespace App\Booking;

use Carbon\CarbonImmutable;

/** A bookable start time (UTC) and the staff members free at that time. */
final readonly class Slot
{
    /** @param list<int> $staffIds */
    public function __construct(
        public CarbonImmutable $start,
        public array $staffIds,
    ) {}
}
