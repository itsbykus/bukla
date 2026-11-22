<?php

namespace App\Billing;

use App\Enums\BillingInterval;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Payments\SubscriptionGateway;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Makes sure the provider has a pricing plan for every paid package and period at today's
 * price (spec §3: prices change from the superadmin panel without code). Provider prices are
 * fixed once created, so a changed price gets a new plan; current subscribers keep the old one.
 */
final class SyncPlanPrices
{
    public function __construct(private readonly SubscriptionGateway $gateway) {}

    /** @return int how many provider pricing plans were created */
    public function handle(): int
    {
        $provider = (string) config('payments.driver');
        $created = 0;

        foreach (Plan::query()->orderBy('sort')->get() as $plan) {
            foreach ([[BillingInterval::Monthly, $plan->monthly_price_minor], [BillingInterval::Yearly, $plan->yearly_price_minor]] as [$interval, $priceMinor]) {
                if ($priceMinor <= 0) {
                    continue;
                }

                $current = PlanPrice::query()->where(['plan_code' => $plan->code, 'interval' => $interval, 'provider' => $provider, 'is_current' => true])->first();
                if ($current && $current->price_minor === $priceMinor && $current->currency === $plan->currency) {
                    continue;
                }

                // One product for every package: iyzico upgrades only between plans of the same product.
                $productRef = PlanPrice::query()->where('provider', $provider)->value('provider_product_ref')
                    ?? $this->gateway->createProduct((string) config('bukla.name'));
                $price = Money::of($priceMinor, $plan->currency);
                $planRef = $this->gateway->createPricingPlan($productRef, $this->planName($plan, $interval, $price), $price, $interval);

                DB::transaction(function () use ($current, $plan, $interval, $price, $provider, $productRef, $planRef) {
                    $current?->update(['is_current' => false]);
                    PlanPrice::create([
                        'plan_code' => $plan->code, 'interval' => $interval, 'price_minor' => $price->amount, 'currency' => $price->currency,
                        'provider' => $provider, 'provider_product_ref' => $productRef, 'provider_plan_ref' => $planRef, 'is_current' => true,
                    ]);
                });
                $created++;
            }
        }

        return $created;
    }

    private function planName(Plan $plan, BillingInterval $interval, Money $price): string
    {
        return $plan->localizedName('tr').' '.__("billing.intervals.{$interval->value}", [], 'tr').' '.$price->format('tr');
    }
}
