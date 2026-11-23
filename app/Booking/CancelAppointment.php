<?php

namespace App\Booking;

use App\Enums\AppointmentStatus;
use App\Enums\OrderStatus;
use App\Models\Appointment;
use App\Models\CustomerPackage;
use App\Models\Order;
use App\Payments\RefundOrder;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Cancels an appointment for the esnaf (panel) or the customer (Randevularım) under the
 * tenant's rules (spec §7): before cancel_notice_hours the payment is refunded in full and a
 * package session comes back; after it the customer may still cancel, but keeps neither.
 * The esnaf always refunds. One transaction, locks in the order → appointment → package
 * order (as in Faz 3), so a double click or a refused refund changes nothing.
 */
final class CancelAppointment
{
    public function __construct(private readonly RefundOrder $refunds) {}

    public function handle(Appointment $appointment, string $by, string $ip = '127.0.0.1', ?CarbonImmutable $now = null): CancelOutcome
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($appointment, $by, $ip, $now) {
            $order = Order::query()->where('appointment_id', $appointment->id)->lockForUpdate()->first();
            $appointment = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            if ($appointment->status !== AppointmentStatus::Confirmed) {
                throw new CancellationNotAllowed('status');
            }
            if ($appointment->starts_at->lte($now)) {
                throw new CancellationNotAllowed('started');
            }

            $late = $by === 'customer' && $now->gt($appointment->cancellationDeadline());
            $refunded = null;
            $sessionReturned = false;

            if (! $late && $order !== null && in_array($order->status, [OrderStatus::Paid, OrderStatus::PartiallyRefunded], true)) {
                // A refused refund throws and rolls everything back: the appointment stays.
                $refund = $this->refunds->handle($order, null, $by, $ip);
                $refunded = Money::of($refund->amount_minor, $order->currency);
            }

            if (! $late && $appointment->customer_package_id !== null) {
                $balance = CustomerPackage::query()->lockForUpdate()->find($appointment->customer_package_id);
                if ($balance !== null && $balance->sessions_used > 0) {
                    $balance->decrement('sessions_used');
                    $sessionReturned = true;
                }
            }

            $appointment->update(['status' => AppointmentStatus::Cancelled, 'cancellation_reason' => $by]);

            return new CancelOutcome($refunded, $sessionReturned, $late);
        });
    }
}
