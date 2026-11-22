<?php

namespace App\Billing;

use App\Enums\BillingInterval;
use App\Enums\SubscriptionStatus;
use App\Models\PlanPrice;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Payments\Data\BillingCustomer;
use App\Payments\Data\CheckoutSession;
use App\Payments\Data\SubscriptionCheckoutRequest;
use App\Payments\SubscriptionGateway;
use LogicException;

/**
 * Opens the provider's subscription form for a paid package (spec §10, §11). Runs in the
 * tenant's context. A form that was opened but never finished is replaced, not a blocker.
 */
final class StartSubscription
{
    public function __construct(
        private readonly SubscriptionGateway $gateway,
        private readonly SyncPlanPrices $sync,
        private readonly CompleteSubscription $complete,
    ) {}

    public function handle(Tenant $tenant, string $planCode, BillingInterval $interval, BillingCustomer $customer): CheckoutSession
    {
        if (Subscription::query()->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::PastDue])->exists()) {
            throw new LogicException('The tenant already has an open subscription.');
        }
        // An earlier form may have been paid with its return lost: ask the provider before dropping it.
        foreach (Subscription::query()->where('status', SubscriptionStatus::Pending)->get() as $pending) {
            if ($this->complete->handle($pending)->status === SubscriptionStatus::Active) {
                throw new LogicException('An earlier subscription form was paid.');
            }
            $pending->refresh()->status === SubscriptionStatus::Pending && $pending->update(['status' => SubscriptionStatus::Cancelled]);
        }

        $price = $this->currentPrice($planCode, $interval);
        if ($price === null) {
            $this->sync->handle(); // first use, or a price changed and the queued sync has not run yet
            $price = $this->currentPrice($planCode, $interval) ?? throw new LogicException("No pricing plan for {$planCode}/{$interval->value}.");
        }

        $subscription = Subscription::create([
            'plan_code' => $planCode,
            'interval' => $interval,
            'plan_price_id' => $price->id,
            'status' => SubscriptionStatus::Pending,
            'provider' => $price->provider,
        ]);

        $session = $this->gateway->startSubscriptionCheckout(new SubscriptionCheckoutRequest($price->provider_plan_ref, route('subscription.return'), $customer));
        $subscription->update(['provider_token' => $session->token]);

        return $session;
    }

    private function currentPrice(string $planCode, BillingInterval $interval): ?PlanPrice
    {
        return PlanPrice::query()->where([
            'plan_code' => $planCode, 'interval' => $interval, 'provider' => (string) config('payments.driver'), 'is_current' => true,
        ])->first();
    }
}
