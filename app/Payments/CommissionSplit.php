<?php

namespace App\Payments;

use App\Support\Money;

/**
 * Platform commission on a charge (spec §10: one rate, provider fee included).
 * commission is rounded half up; the tenant gets the rest, so the parts always add up.
 */
final readonly class CommissionSplit
{
    private function __construct(
        public Money $charged,
        public Money $commission,
        public Money $toTenant,
    ) {}

    public static function of(Money $charged, int $bps): self
    {
        $commission = $charged->percentage($bps);

        return new self($charged, $commission, $charged->subtract($commission));
    }
}
