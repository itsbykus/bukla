<?php

namespace App\Booking;

/**
 * Who is booking. Phone must already be E.164 (see PhoneNumber::normalize). $verified: the
 * customer proved the phone with a code (Faz 4), so their typed e-mail may update the record.
 */
final readonly class CustomerData
{
    public function __construct(
        public string $name,
        public string $phone,
        public ?string $email = null,
        public bool $verified = false,
    ) {}
}
