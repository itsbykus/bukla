<?php

namespace App\Billing;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Payments\PaymentProviderError;
use App\Payments\SubscriptionGateway;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * A renewal result from the provider webhook, applied once per provider order and only when
 * the provider's own subscription status confirms it (ACTIVE for success, UNPAID for failure).
 * Success: the period runs until max(current end, now + one period), so the report of the very
 * first charge does not add a second period. Failure: past due, with retries and a grace period.
 */
final class HandleSubscriptionEvent
{
    public function __construct(
        private readonly SubscriptionLocator $locator,
        private readonly CurrentTenant $current,
        private readonly SubscriptionGateway $gateway,
    ) {}

    public function handle(array $payload): void
    {
        $found = $this->locator->byRef($payload['subscriptionReferenceCode'] ?? null);
        $orderRef = (string) ($payload['orderReferenceCode'] ?? '');
        $type = match ($payload['iyziEventType'] ?? null) {
            'subscription.order.success' => 'renewed',
            'subscription.order.failure' => 'failed',
            default => null,
        };
        if ($found === null || $orderRef === '' || $type === null) {
            return;
        }

        // The body is only a hint (signatures are optional): apply it only if the provider agrees.
        try {
            $status = $this->gateway->getSubscription((string) $payload['subscriptionReferenceCode'])->status;
        } catch (PaymentProviderError) {
            return; // iyzico repeats the notification; the daily job also retries
        }
        if (($type === 'renewed' && $status !== 'ACTIVE') || ($type === 'failed' && $status !== 'UNPAID')) {
            return;
        }

        [$tenant, $id] = $found;
        $this->current->run($tenant, fn () => $this->apply($id, $orderRef, $type, $payload));
    }

    private function apply(int $id, string $orderRef, string $type, array $payload): void
    {
        try {
            DB::transaction(function () use ($id, $orderRef, $type, $payload) {
                $subscription = Subscription::query()->lockForUpdate()->findOrFail($id);
                SubscriptionEvent::create(['subscription_id' => $id, 'order_ref' => $orderRef, 'type' => $type, 'payload' => $payload]);
                $now = CarbonImmutable::now();

                if ($type === 'renewed') {
                    $next = CompleteSubscription::nextPeriodEnd($now, $subscription->interval);
                    $subscription->update([
                        'current_period_end' => $subscription->current_period_end?->greaterThan($next) ? $subscription->current_period_end : $next,
                        'status' => $subscription->status === SubscriptionStatus::PastDue ? SubscriptionStatus::Active : $subscription->status,
                        'past_due_since' => null,
                        'last_failed_order_ref' => null,
                        'last_retry_at' => null,
                    ]);

                    return;
                }

                if (in_array($subscription->status, [SubscriptionStatus::Active, SubscriptionStatus::PastDue], true)) {
                    $subscription->update([
                        'status' => SubscriptionStatus::PastDue,
                        'past_due_since' => $subscription->past_due_since ?? $now,
                        'last_failed_order_ref' => $orderRef,
                    ]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            // The same provider order again (webhooks repeat): already applied.
        }
    }
}
