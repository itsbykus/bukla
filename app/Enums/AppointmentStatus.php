<?php

namespace App\Enums;

enum AppointmentStatus: string
{
    case PendingPayment = 'pending_payment';
    case Confirmed = 'confirmed';
    case Completed = 'completed';
    case NoShow = 'no_show';
    case Cancelled = 'cancelled';

    /** Statuses that occupy the staff member's time. */
    public static function active(): array
    {
        return array_values(array_filter(self::cases(), fn (self $s) => $s !== self::Cancelled));
    }
}
