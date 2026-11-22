<?php

namespace App\Payments;

use App\Enums\AppointmentStatus;
use App\Enums\OrderStatus;
use App\Enums\TenantStatus;
use App\Models\Appointment;
use App\Models\Order;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Frees paid slots whose payment did not arrive in time (spec §8, ~10 minutes): the
 * appointment is cancelled as hold_expired and its pending order expires. Without a tenant
 * context (scheduler) it walks every tenant, each inside its own context.
 *
 * Locks are taken orders first, like CompleteCheckout, and an order being completed right now
 * is skipped (SKIP LOCKED), so the two never deadlock and a booking never waits on a payment.
 */
final class ReleaseExpiredHolds
{
    public function __construct(private readonly CurrentTenant $current) {}

    public function handle(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();

        if ($this->current->id() !== null) {
            return $this->releaseInCurrentTenant($now);
        }

        $released = 0;
        Tenant::query()->where('status', TenantStatus::Active)->select('id')->each(function (Tenant $tenant) use ($now, &$released) {
            try {
                $released += $this->current->run($tenant, fn () => $this->releaseInCurrentTenant($now));
            } catch (Throwable $e) {
                report($e); // one tenant must not stop the others
            }
        });

        return $released;
    }

    /** Frees one hold now (customer gave up, or the provider could not open the form). */
    public function release(Appointment $appointment, OrderStatus $orderStatus = OrderStatus::Expired, ?string $failureReason = null): void
    {
        DB::transaction(function () use ($appointment, $orderStatus, $failureReason) {
            Order::query()->where('appointment_id', $appointment->id)->where('status', OrderStatus::Pending)
                ->update(array_filter(['status' => $orderStatus, 'failure_reason' => $failureReason]));
            Appointment::query()->whereKey($appointment->id)->where('status', AppointmentStatus::PendingPayment)
                ->update(['status' => AppointmentStatus::Cancelled, 'cancellation_reason' => 'hold_expired', 'hold_expires_at' => null]);
        });
    }

    private function releaseInCurrentTenant(CarbonImmutable $now): int
    {
        return DB::transaction(function () use ($now) {
            $expired = Appointment::query()
                ->where('status', AppointmentStatus::PendingPayment)
                ->where('hold_expires_at', '<=', $now)
                ->pluck('id');
            if ($expired->isEmpty()) {
                return 0;
            }

            $withOrder = Order::query()->whereIn('appointment_id', $expired)->where('status', OrderStatus::Pending)->pluck('appointment_id');
            $locked = Order::query()->whereIn('appointment_id', $expired)->where('status', OrderStatus::Pending)
                ->lock('for update skip locked')->get(['id', 'appointment_id']);
            $busy = $withOrder->diff($locked->pluck('appointment_id'));
            $release = $expired->diff($busy)->values();

            Order::query()->whereKey($locked->pluck('id'))->update(['status' => OrderStatus::Expired, 'updated_at' => $now]);

            return Appointment::query()->whereKey($release)->where('status', AppointmentStatus::PendingPayment)->update([
                'status' => AppointmentStatus::Cancelled,
                'cancellation_reason' => 'hold_expired',
                'hold_expires_at' => null,
                'updated_at' => $now,
            ]);
        });
    }
}
