<?php

namespace App\Enums;

enum LocationMode: string
{
    case InPerson = 'in_person';
    case Online = 'online';
    case Both = 'both';

    /** Whether an appointment at $location is possible for an offer with this mode. */
    public function allows(LocationMode $location): bool
    {
        return $location !== self::Both && ($this === self::Both || $this === $location);
    }
}
