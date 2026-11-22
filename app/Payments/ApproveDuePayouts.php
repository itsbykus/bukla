<?php

namespace App\Payments;

use App\Enums\AppointmentStatus;
use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Enums\TenantStatus;
use App\Models\Order;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Releases the tenant's share from the provider pool once the service is behind us:
 * config('payments.approve_after_hours') after the appointment ends, unless it was cancelled
 * (a no-show keeps the deposit, so it is approved too). Failures stay "held" and retry next run.
 */
final class ApproveDuePayouts
{
    public function __construct(
        private readonly CurrentTenant $current,
        private readonly PaymentGateway $gateway,
    ) {}

    public function handle(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $approved = 0;

        Tenant::query()->where('status', TenantStatus::Active)->select('id')->each(function (Tenant $tenant) use ($now, &$approved) {
            $approved += $this->current->run($tenant, fn () => $this->approveInCurrentTenant($now));
        });

        return $approved;
    }

    private function approveInCurrentTenant(CarbonImmutable $now): int
    {
        $due = $now->subHours(config('payments.approve_after_hours'));
        $count = 0;

        Order::query()
            ->whereIn('status', [OrderStatus::Paid, OrderStatus::PartiallyRefunded])
            ->where('payout_status', PayoutStatus::Held)
            ->whereNotNull('provider_transaction_id')
            ->whereHas('appointment', fn ($query) => $query
                ->whereIn('status', [AppointmentStatus::Confirmed, AppointmentStatus::Completed, AppointmentStatus::NoShow])
                ->where('ends_at', '<=', $due))
            ->each(function (Order $order) use ($now, &$count) {
                try {
                    $this->gateway->approveItem($order->provider_transaction_id);
                } catch (PaymentProviderError $e) {
                    Log::warning('payments.approve_failed', ['order' => $order->id, 'code' => $e->providerCode]);

                    return;
                }

                $order->update(['payout_status' => PayoutStatus::Approved, 'payout_approved_at' => $now]);
                $count++;
            });

        return $count;
    }
}
