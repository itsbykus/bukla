<?php

namespace App\Booking;

/** Who is booking. Phone must already be E.164 (see PhoneNumber::normalize). */
final readonly class CustomerData
{
    public function __construct(
        public string $name,
        public string $phone,
        public ?string $email = null,
    ) {}
}
