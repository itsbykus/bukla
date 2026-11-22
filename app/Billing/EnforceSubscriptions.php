<?php

namespace App\Billing;

use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Payments\PaymentProviderError;
use App\Payments\SubscriptionGateway;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Daily: retries unpaid renewals, and after config('payments.subscription.grace_days') (or at
 * the end of a cancelled period) moves the tenant to the free plan. Nothing is deleted and no
 * staff is deactivated here; downgrade rules for extra staff come in Faz 7.
 */
final class EnforceSubscriptions
{
    public const FREE_PLAN = 'baslangic';

    public function __construct(
        private readonly CurrentTenant $current,
        private readonly SubscriptionGateway $gateway,
    ) {}

    public function handle(?CarbonImmutable $now = null): void
    {
        $now ??= CarbonImmutable::now();

        Tenant::query()->where('status', TenantStatus::Active)->select('id')->each(
            fn (Tenant $tenant) => $this->current->run($tenant, fn () => $this->enforce($now)),
        );
    }

    private function enforce(CarbonImmutable $now): void
    {
        $graceEnds = $now->subDays(config('payments.subscription.grace_days'));
        $retryDue = $now->subHours(config('payments.subscription.retry_every_hours'));

        foreach (Subscription::query()->whereIn('status', [SubscriptionStatus::PastDue, SubscriptionStatus::Cancelled])->get() as $s) {
            if ($s->status === SubscriptionStatus::PastDue && $s->past_due_since !== null && $s->past_due_since->lessThanOrEqualTo($graceEnds)) {
                $this->call(fn () => $this->gateway->cancelSubscription((string) $s->provider_subscription_ref), $s);
                $this->expire($s);

                continue;
            }

            if ($s->status === SubscriptionStatus::PastDue && $s->last_failed_order_ref !== null
                && ($s->last_retry_at ?? $s->past_due_since)?->lessThanOrEqualTo($retryDue)) {
                $this->call(fn () => $this->gateway->retryPayment($s->last_failed_order_ref), $s);
                $s->update(['last_retry_at' => $now]);

                continue;
            }

            if ($s->status === SubscriptionStatus::Cancelled && $s->cancel_at_period_end && $s->current_period_end?->lessThanOrEqualTo($now)) {
                $this->expire($s);
            }
        }
    }

    private function expire(Subscription $subscription): void
    {
        $subscription->update(['status' => SubscriptionStatus::Expired]);
        $subscription->tenant->update(['plan_code' => self::FREE_PLAN]);
    }

    private function call(callable $call, Subscription $subscription): void
    {
        try {
            $call();
        } catch (PaymentProviderError $e) {
            Log::warning('billing.provider_call_failed', ['subscription' => $subscription->id, 'code' => $e->providerCode]);
        }
    }
}
