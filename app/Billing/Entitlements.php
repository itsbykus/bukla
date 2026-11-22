<?php

namespace App\Billing;

use App\Enums\Feature;
use App\Enums\Limit;
use App\Models\Plan;
use App\Models\Tenant;
use LogicException;

/**
 * Single place that answers "may this tenant do X / how much / at what rate".
 * Reads the plan row every time so superadmin edits apply without code changes.
 */
final class Entitlements
{
    public function can(Tenant $tenant, Feature $feature): bool
    {
        return $this->plan($tenant)->hasFeature($feature);
    }

    /** null = unlimited */
    public function limit(Tenant $tenant, Limit $limit): ?int
    {
        $plan = $this->plan($tenant);

        return match ($limit) {
            Limit::Staff => $plan->staff_limit,
            Limit::PlatformWhatsappMessages => $plan->platform_whatsapp_monthly_limit,
        };
    }

    public function commissionBps(Tenant $tenant, bool $ownProvider = false): int
    {
        $plan = $this->plan($tenant);

        if (! $ownProvider) {
            return $plan->commission_bps;
        }

        if (! $plan->hasFeature(Feature::OwnPaymentProvider) || $plan->own_provider_commission_bps === null) {
            throw new LogicException("Plan {$plan->code} does not allow an own payment provider.");
        }

        return $plan->own_provider_commission_bps;
    }

    private function plan(Tenant $tenant): Plan
    {
        return Plan::findOrFail($tenant->plan_code);
    }
}
