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

/**
 * Frees paid slots whose payment did not arrive in time (spec §8, ~10 minutes): the
 * appointment is cancelled as hold_expired and its pending order expires. Without a tenant
 * context (scheduler) it walks every tenant, each inside its own context.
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
            $released += $this->current->run($tenant, fn () => $this->releaseInCurrentTenant($now));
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
            $ids = Appointment::query()
                ->where('status', AppointmentStatus::PendingPayment)
                ->where('hold_expires_at', '<=', $now)
                ->lockForUpdate()
                ->pluck('id');

            if ($ids->isEmpty()) {
                return 0;
            }

            Order::query()->whereIn('appointment_id', $ids)->where('status', OrderStatus::Pending)
                ->update(['status' => OrderStatus::Expired, 'updated_at' => $now]);

            return Appointment::query()->whereKey($ids)->update([
                'status' => AppointmentStatus::Cancelled,
                'cancellation_reason' => 'hold_expired',
                'hold_expires_at' => null,
                'updated_at' => $now,
            ]);
        });
    }
}
