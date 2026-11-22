<?php

namespace App\Payments;

use App\Enums\OrderStatus;
use App\Enums\TenantStatus;
use App\Models\Order;
use App\Models\Tenant;
use App\Payments\Checkout\CompleteCheckout;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Safety net for payments whose return never reached us (closed browser, no webhook — always
 * the case locally): asks the provider again for recent open orders (pending, expired, failed).
 * Orders still pending when the window ends expire and release their holds. Refunds the
 * provider refused earlier are retried. One broken order never stops the run.
 */
final class ReconcilePendingOrders
{
    public function __construct(
        private readonly CurrentTenant $current,
        private readonly CompleteCheckout $complete,
        private readonly ReleaseExpiredHolds $holds,
    ) {}

    public function handle(?CarbonImmutable $now = null): void
    {
        $now ??= CarbonImmutable::now();

        Tenant::query()->where('status', TenantStatus::Active)->select('id')->each(function (Tenant $tenant) use ($now) {
            try {
                $this->current->run($tenant, fn () => $this->reconcile($now));
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    private function reconcile(CarbonImmutable $now): void
    {
        $since = $now->subMinutes(config('payments.reconcile_window_minutes'));

        $this->eachSafely(
            Order::query()->whereIn('status', [OrderStatus::Pending, OrderStatus::Expired, OrderStatus::Failed])
                ->whereNotNull('provider_token')->where('created_at', '>=', $since),
            fn (Order $order) => $this->complete->handle($order, final: false),
        );

        $this->eachSafely(
            Order::query()->where('status', OrderStatus::RefundPending),
            fn (Order $order) => $this->complete->retryRefund($order),
        );

        $this->eachSafely(
            Order::query()->with('appointment')->where('status', OrderStatus::Pending)->where('created_at', '<', $since),
            function (Order $order) {
                $order->appointment
                    ? $this->holds->release($order->appointment)
                    : $order->update(['status' => OrderStatus::Expired]);
                $order->refresh()->status === OrderStatus::Pending && $order->update(['status' => OrderStatus::Expired]);
            },
        );
    }

    private function eachSafely($query, callable $callback): void
    {
        foreach ($query->lazyById() as $order) {
            try {
                $callback($order);
            } catch (PaymentProviderError) {
                // Not answerable now (e.g. the form is still open): next run.
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
