<?php

namespace App\Enums;

enum OfferType: string
{
    case Service = 'service';
    case Package = 'package';
    case Membership = 'membership';
    case Digital = 'digital';

    /** The plan feature that allows selling this type online; services are always allowed (null). */
    public function feature(): ?Feature
    {
        return match ($this) {
            self::Service => null,
            self::Package => Feature::SessionPackages,
            self::Membership => Feature::Memberships,
            self::Digital => Feature::DigitalProducts,
        };
    }
}
