<?php

namespace App\Payments\Data;

use Carbon\CarbonImmutable;

/** status is the provider's value: ACTIVE, PENDING, UNPAID, UPGRADED, CANCELED or EXPIRED. */
final readonly class SubscriptionInfo
{
    public function __construct(
        public string $ref,
        public ?string $customerRef,
        public string $status,
        public ?CarbonImmutable $startedAt,
        public ?CarbonImmutable $endsAt,
    ) {}
}
