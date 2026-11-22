<?php

namespace App\Billing;

use App\Enums\BillingInterval;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Payments\SubscriptionGateway;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Back from the subscription form: activate and switch the package, once (row locked). */
final class CompleteSubscription
{
    public function __construct(private readonly SubscriptionGateway $gateway) {}

    public function handle(Subscription $subscription): Subscription
    {
        return DB::transaction(function () use ($subscription) {
            $subscription = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);
            if ($subscription->status !== SubscriptionStatus::Pending || $subscription->provider_token === null) {
                return $subscription;
            }

            $info = $this->gateway->fetchSubscriptionCheckout($subscription->provider_token);
            if ($info->status !== 'ACTIVE') {
                $subscription->update(['status' => SubscriptionStatus::Cancelled]);

                return $subscription;
            }

            $subscription->update([
                'status' => SubscriptionStatus::Active,
                'provider_subscription_ref' => $info->ref,
                'provider_customer_ref' => $info->customerRef,
                'current_period_end' => $info->endsAt ?? self::nextPeriodEnd($info->startedAt ?? CarbonImmutable::now(), $subscription->interval),
            ]);
            $subscription->tenant->update(['plan_code' => $subscription->plan_code]);

            return $subscription;
        });
    }

    public static function nextPeriodEnd(CarbonImmutable $from, BillingInterval $interval): CarbonImmutable
    {
        return $interval === BillingInterval::Yearly ? $from->addYearNoOverflow() : $from->addMonthNoOverflow();
    }
}
