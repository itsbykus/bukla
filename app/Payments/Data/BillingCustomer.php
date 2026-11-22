<?php

namespace App\Payments\Data;

/** Who pays the platform; identityNumber falls back to 11111111111 when the tenant leaves it empty. */
final readonly class BillingCustomer
{
    public function __construct(
        public string $name,
        public string $surname,
        public string $email,
        public string $gsmNumber,
        public string $identityNumber,
        public string $address,
        public string $city,
    ) {}
}
