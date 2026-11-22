<?php

namespace App\Payments\Data;

use App\Enums\SubMerchantType;

final readonly class SubMerchant
{
    public function __construct(
        public SubMerchantType $type,
        public string $externalId,
        public string $contactName,
        public string $contactSurname,
        public string $email,
        public string $gsmNumber,
        public string $address,
        public ?string $iban,
        public ?string $identityNumber,
        public ?string $taxOffice,
        public ?string $taxNumber,
        public ?string $legalCompanyTitle,
    ) {}
}
