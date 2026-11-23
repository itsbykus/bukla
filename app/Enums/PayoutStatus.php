<?php

namespace App\Enums;

/** Where the tenant's share is: none (unpaid order), held in the provider pool, approved for transfer, refunded. */
enum PayoutStatus: string
{
    case None = 'none';
    case Held = 'held';
    case Approved = 'approved';
    case Refunded = 'refunded';
    /** Paid into the tenant's own provider account (Faz 7): no payout to manage. */
    case Direct = 'direct';
}
