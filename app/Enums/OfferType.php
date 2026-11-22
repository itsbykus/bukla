<?php

namespace App\Enums;

enum OfferType: string
{
    case Service = 'service';
    case Package = 'package';
    case Membership = 'membership';
    case Digital = 'digital';
}
