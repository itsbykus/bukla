<?php

namespace App\Payments\Checkout;

use App\Enums\AppointmentStatus;
use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Models\Appointment;
use App\Models\Order;
use App\Models\Refund;
use App\Payments\Data\CheckoutResult;
use App\Payments\PaymentGateway;
use App\Payments\PaymentProviderError;
use App\Payments\ReleaseExpiredHolds;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Applies the provider's authoritative result to an order, exactly once (the row is locked;
 * anything not pending/expired is left alone). Return, webhook and reconcile all end here.
 * $final = false (reconcile) treats "not paid yet" as "still paying" instead of a failure.
 */
final class CompleteCheckout
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly ReleaseExpiredHolds $holds,
    ) {}

    public function handle(Order $order, bool $final = true): Order
    {
        return DB::transaction(function () use ($order, $final) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            if (! in_array($order->status, [OrderStatus::Pending, OrderStatus::Expired], true) || $order->provider_token === null) {
                return $order;
            }

            $result = $this->gateway->fetchCheckout($order->provider_token);

            if ($result->fraudStatus === 0) {
                return $order; // under review at the provider: ask again later
            }

            if (! $result->paid) {
                if ($final && $order->status === OrderStatus::Pending) {
                    $this->holds->release($order->appointment, OrderStatus::Failed, mb_substr((string) $result->failureReason, 0, 250));
                }

                return $order->refresh();
            }

            if ($result->basketId !== $order->id || ! $result->paidAmount?->equals($order->amount())) {
                Log::warning('payments.mismatch', ['order' => $order->id, 'basket' => $result->basketId, 'paid' => $result->paidAmount?->amount]);

                return $this->refundUnwanted($order, $result, 'mismatch');
            }

            $order->fill([
                'status' => OrderStatus::Paid,
                'paid_at' => now(),
                'provider_payment_id' => $result->paymentId,
                'provider_transaction_id' => $result->transactionId,
                'provider_fee_minor' => $result->providerFee?->amount,
                'payout_status' => PayoutStatus::Held,
                'failure_reason' => null,
            ])->save();

            if (! $this->confirmAppointment($order->appointment)) {
                // The hold had expired and someone else took the time meanwhile.
                return $this->refundUnwanted($order, $result, 'slot_lost');
            }

            return $order;
        });
    }

    /** pending → confirmed; an expired hold is re-confirmed only if the time is still free. */
    private function confirmAppointment(Appointment $appointment): bool
    {
        if ($appointment->status === AppointmentStatus::PendingPayment) {
            $appointment->update(['status' => AppointmentStatus::Confirmed, 'hold_expires_at' => null]);

            return true;
        }

        if ($appointment->status !== AppointmentStatus::Cancelled || $appointment->cancellation_reason !== 'hold_expired') {
            return $appointment->status === AppointmentStatus::Confirmed;
        }

        try {
            DB::transaction(fn () => $appointment->update(['status' => AppointmentStatus::Confirmed, 'cancellation_reason' => null]));

            return true;
        } catch (QueryException $e) {
            if (! str_contains($e->getMessage(), 'appointments_no_overlap')) {
                throw $e;
            }
            $appointment->refresh()->update(['cancellation_reason' => 'slot_lost']);

            return false;
        }
    }

    /** Gives back a payment we cannot keep (mismatch, lost slot); the hold is released. */
    private function refundUnwanted(Order $order, CheckoutResult $result, string $reason): Order
    {
        $paid = $result->paidAmount ?? $order->amount();
        $refundable = Money::of(min($paid->amount, $order->amount_minor), $order->currency);

        try {
            $reference = $result->transactionId ? $this->gateway->refundItem($result->transactionId, $paid, (string) (request()?->ip() ?? '127.0.0.1')) : null;
        } catch (PaymentProviderError $e) {
            Log::error('payments.refund_failed', ['order' => $order->id, 'reason' => $reason, 'code' => $e->providerCode]);
            $reference = null;
        }

        Refund::create([
            'order_id' => $order->id,
            'amount_minor' => $refundable->amount,
            'commission_minor' => $reason === 'slot_lost' ? $order->commission_minor : 0,
            'reason' => $reason,
            'provider_reference' => $reference,
        ]);

        $order->fill([
            'status' => OrderStatus::Refunded,
            'refunded_minor' => $refundable->amount,
            'payout_status' => PayoutStatus::Refunded,
            'failure_reason' => $reason,
            'provider_payment_id' => $result->paymentId,
            'provider_transaction_id' => $result->transactionId,
        ])->save();

        if ($order->appointment->status === AppointmentStatus::PendingPayment) {
            $order->appointment->update(['status' => AppointmentStatus::Cancelled, 'cancellation_reason' => $reason, 'hold_expires_at' => null]);
        }

        return $order;
    }
}
