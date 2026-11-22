<?php

namespace App\Enums;

/** draft = not registered with the provider yet; active = can take payments; rejected = provider refused. */
enum PayoutProfileStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Rejected = 'rejected';
}
