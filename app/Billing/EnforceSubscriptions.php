<?php

namespace App\Billing;

use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Payments\Data\SubscriptionInfo;
use App\Payments\PaymentProviderError;
use App\Payments\SubscriptionGateway;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Daily. Webhooks can be lost, so the provider's own subscription status decides:
 * - past due: retried every config('payments.subscription.retry_every_hours'); after
 *   config('payments.subscription.grace_days') the provider is asked once more, and only if it
 *   still is not active the subscription is cancelled there and the tenant moves to the free plan;
 * - active but past its period end: synced (renewed, unpaid, or ended);
 * - cancelled by the esnaf: ends at the period end;
 * - a provider cancel that failed is retried.
 * Nothing is deleted and no staff is deactivated here (Faz 7).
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
            fn (Tenant $tenant) => $this->current->run($tenant, fn () => $this->enforceTenant($now)),
        );
    }

    private function enforceTenant(CarbonImmutable $now): void
    {
        $subscriptions = Subscription::query()
            ->where(fn ($query) => $query
                ->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::PastDue, SubscriptionStatus::Cancelled])
                ->orWhere('provider_cancel_pending', true))
            ->get();

        foreach ($subscriptions as $subscription) {
            try {
                $this->enforce($subscription, $now);
            } catch (Throwable $e) {
                report($e); // one subscription must not stop the others
            }
        }
    }

    private function enforce(Subscription $s, CarbonImmutable $now): void
    {
        if ($s->provider_cancel_pending) {
            $this->cancelAtProvider($s);
            if ($s->status === SubscriptionStatus::Expired) {
                return;
            }
        }

        match ($s->status) {
            SubscriptionStatus::PastDue => $this->pastDue($s, $now),
            SubscriptionStatus::Active => $s->current_period_end?->lessThanOrEqualTo($now) ? $this->syncEndedPeriod($s, $now) : null,
            SubscriptionStatus::Cancelled => $s->cancel_at_period_end && $s->current_period_end?->lessThanOrEqualTo($now) ? $this->expire($s) : null,
            default => null,
        };
    }

    private function pastDue(Subscription $s, CarbonImmutable $now): void
    {
        $graceEnds = $now->subDays(config('payments.subscription.grace_days'));

        if ($s->past_due_since !== null && $s->past_due_since->lessThanOrEqualTo($graceEnds)) {
            $info = $this->info($s);
            if ($info === null) {
                return; // provider unreachable: never downgrade blind, try again tomorrow
            }
            if ($info->status === 'ACTIVE') {
                $this->recover($s, $now);

                return;
            }
            $this->cancelAtProvider($s);
            $this->expire($s);

            return;
        }

        $retryDue = $now->subHours(config('payments.subscription.retry_every_hours'));
        if ($s->last_failed_order_ref !== null && ($s->last_retry_at ?? $s->past_due_since)?->lessThanOrEqualTo($retryDue)) {
            $this->call(fn () => $this->gateway->retryPayment($s->last_failed_order_ref), $s);
            $s->update(['last_retry_at' => $now]);

            if ($this->info($s)?->status === 'ACTIVE') {
                $this->recover($s, $now);
            }
        }
    }

    /** No renewal webhook arrived for an active subscription whose period ended. */
    private function syncEndedPeriod(Subscription $s, CarbonImmutable $now): void
    {
        $info = $this->info($s);

        match ($info?->status) {
            'ACTIVE' => $s->update(['current_period_end' => $this->nextEnd($s, $now)]),
            'UNPAID' => $s->update(['status' => SubscriptionStatus::PastDue, 'past_due_since' => $now]),
            'CANCELED', 'EXPIRED' => $this->expire($s),
            default => null,
        };
    }

    private function recover(Subscription $s, CarbonImmutable $now): void
    {
        $s->update([
            'status' => SubscriptionStatus::Active,
            'past_due_since' => null,
            'last_failed_order_ref' => null,
            'last_retry_at' => null,
            'current_period_end' => $this->nextEnd($s, $now),
        ]);
    }

    private function nextEnd(Subscription $s, CarbonImmutable $now): CarbonImmutable
    {
        $end = $s->current_period_end ?? $now;
        while ($end->lessThanOrEqualTo($now)) {
            $end = CompleteSubscription::nextPeriodEnd($end, $s->interval);
        }

        return $end;
    }

    private function cancelAtProvider(Subscription $s): void
    {
        try {
            $this->gateway->cancelSubscription((string) $s->provider_subscription_ref);
            $s->update(['provider_cancel_pending' => false]);
        } catch (PaymentProviderError $e) {
            Log::warning('billing.cancel_failed', ['subscription' => $s->id, 'code' => $e->providerCode]);
            $s->update(['provider_cancel_pending' => true]);
        }
    }

    private function expire(Subscription $subscription): void
    {
        $subscription->update(['status' => SubscriptionStatus::Expired]);
        $subscription->tenant->update(['plan_code' => self::FREE_PLAN]);
    }

    private function info(Subscription $s): ?SubscriptionInfo
    {
        try {
            return $this->gateway->getSubscription((string) $s->provider_subscription_ref);
        } catch (PaymentProviderError $e) {
            Log::warning('billing.status_unavailable', ['subscription' => $s->id, 'code' => $e->providerCode]);

            return null;
        }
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
