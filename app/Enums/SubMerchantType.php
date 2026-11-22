<?php

namespace App\Enums;

enum SubMerchantType: string
{
    case Personal = 'personal';
    case PrivateCompany = 'private_company';
    case LimitedCompany = 'limited_company';

    public function iyzico(): string
    {
        return match ($this) {
            self::Personal => 'PERSONAL',
            self::PrivateCompany => 'PRIVATE_COMPANY',
            self::LimitedCompany => 'LIMITED_OR_JOINT_STOCK_COMPANY',
        };
    }
}
