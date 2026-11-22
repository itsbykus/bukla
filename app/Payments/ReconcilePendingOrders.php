<?php

namespace App\Payments;

use App\Enums\OrderStatus;
use App\Enums\TenantStatus;
use App\Models\Order;
use App\Models\Tenant;
use App\Payments\Checkout\CompleteCheckout;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;

/**
 * Safety net for payments whose return never reached us (closed browser, no webhook — always
 * the case locally): asks the provider again for recent pending or expired orders. Orders still
 * unpaid when the window ends expire, and their holds are released.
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

        Tenant::query()->where('status', TenantStatus::Active)->select('id')->each(
            fn (Tenant $tenant) => $this->current->run($tenant, fn () => $this->reconcile($now)),
        );
    }

    private function reconcile(CarbonImmutable $now): void
    {
        $since = $now->subMinutes(config('payments.reconcile_window_minutes'));

        Order::query()->whereIn('status', [OrderStatus::Pending, OrderStatus::Expired])
            ->whereNotNull('provider_token')->where('created_at', '>=', $since)
            ->each(function (Order $order) {
                try {
                    $this->complete->handle($order, final: false);
                } catch (PaymentProviderError) {
                    // Not answerable yet (e.g. the form is still open): next run.
                }
            });

        Order::query()->with('appointment')->where('status', OrderStatus::Pending)->where('created_at', '<', $since)
            ->each(function (Order $order) {
                $order->appointment
                    ? $this->holds->release($order->appointment)
                    : $order->update(['status' => OrderStatus::Expired]);
                $order->refresh()->status === OrderStatus::Pending && $order->update(['status' => OrderStatus::Expired]);
            });
    }
}
