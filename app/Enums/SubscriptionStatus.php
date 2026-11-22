<?php

namespace App\Enums;

/** pending = form opened; active; past_due = a renewal failed (grace period); cancelled = ends at period end; expired = over. */
enum SubscriptionStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case PastDue = 'past_due';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
}
