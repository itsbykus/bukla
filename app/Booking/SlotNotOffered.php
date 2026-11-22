<?php

namespace App\Booking;

use RuntimeException;

/** The requested offer/time/location cannot be booked (inactive, paid, off-grid, outside the window…). */
final class SlotNotOffered extends RuntimeException
{
    public const OFFER = 'offer';

    public const TIME = 'time';

    public const LOCATION = 'location';

    public function __construct(public readonly string $reason)
    {
        parent::__construct("Not bookable: {$reason}");
    }
}
