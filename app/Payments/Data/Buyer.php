<?php

namespace App\Payments\Data;

/** The paying customer as the provider needs it (placeholders where we do not ask; plan Global Constraints). */
final readonly class Buyer
{
    public function __construct(
        public string $id,
        public string $name,
        public string $surname,
        public string $email,
        public string $gsmNumber,
        public string $address,
        public string $ip,
    ) {}
}
