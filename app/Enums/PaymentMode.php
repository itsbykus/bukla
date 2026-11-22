<?php

namespace App\Enums;

enum PaymentMode: string
{
    case Full = 'full';
    case Deposit = 'deposit';
    case Unpaid = 'unpaid';
}
