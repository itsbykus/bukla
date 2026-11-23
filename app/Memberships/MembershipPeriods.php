<?php

namespace App\Memberships;

use App\Models\Customer;
use App\Models\CustomerPackage;
use App\Models\Offer;
use Carbon\CarbonImmutable;

/**
 * Membership months (spec §5): a new period starts where the customer's last period of the same
 * membership ends, or at payment if that one is over. Periods never overlap and leave no gap.
 * Call inside a transaction: the customer row is the lock two simultaneous payments queue on.
 */
final class MembershipPeriods
{
    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} start and end of the new period */
    public function next(Offer $membership, Customer $customer, CarbonImmutable $paidAt): array
    {
        Customer::query()->whereKey($customer->getKey())->lockForUpdate()->first();

        $lastEnd = CustomerPackage::query()->where('customer_id', $customer->id)->where('offer_id', $membership->id)
            ->whereNotNull('starts_at')->max('expires_at');
        $start = $lastEnd !== null && CarbonImmutable::parse($lastEnd)->greaterThan($paidAt) ? CarbonImmutable::parse($lastEnd) : $paidAt;

        return [$start, $start->addMonthNoOverflow()];
    }
}
