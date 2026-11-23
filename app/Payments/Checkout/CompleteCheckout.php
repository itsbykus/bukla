<?php

namespace App\Payments\Checkout;

use App\Enums\AppointmentStatus;
use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Models\Appointment;
use App\Models\Order;
use App\Models\Refund;
use App\Payments\Data\CheckoutResult;
use App\Payments\PaymentGateways;
use App\Payments\PaymentProviderError;
use App\Payments\ReleaseExpiredHolds;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Applies the provider's authoritative result to an order, exactly once (the row is locked).
 * Return, webhook and reconcile all end here. Pending, expired and failed orders are still
 * open: a failed order can turn paid if the customer tried again in the same form.
 * $final = false (webhook, reconcile) treats "not paid yet" as "still paying"; only the
 * customer's own return can fail an order.
 */
final class CompleteCheckout
{
    private const OPEN = [OrderStatus::Pending, OrderStatus::Expired, OrderStatus::Failed];

    public function __construct(
        private readonly PaymentGateways $gateways,
        private readonly ReleaseExpiredHolds $holds,
        private readonly FulfilPurchase $fulfil,
    ) {}

    public function handle(Order $order, bool $final = true): Order
    {
        return DB::transaction(function () use ($order, $final) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            if (! in_array($order->status, self::OPEN, true) || $order->provider_token === null) {
                return $order;
            }

            $result = $this->gateways->forOrder($order)->fetchCheckout($order->provider_token);

            if ($result->fraudStatus === 0) {
                return $order; // under review at the provider: ask again later
            }

            if (! $result->paid) {
                if ($final && $order->status === OrderStatus::Pending) {
                    $reason = mb_substr((string) $result->failureReason, 0, 250);
                    $order->appointment
                        ? $this->holds->release($order->appointment, OrderStatus::Failed, $reason)
                        : $order->update(['status' => OrderStatus::Failed, 'failure_reason' => $reason]);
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
                'payout_status' => $order->provider_account === 'own' ? PayoutStatus::Direct : PayoutStatus::Held,
                'failure_reason' => null,
            ])->save();

            if ($order->appointment === null) {
                $this->fulfil->handle($order); // a package or a digital file (Faz 4)

                return $order;
            }

            if (! $this->confirmAppointment($order->appointment)) {
                // The hold had expired and someone else took the time meanwhile.
                return $this->refundUnwanted($order, $result, 'slot_lost');
            }

            return $order;
        });
    }

    /** Retries a refund the provider refused earlier (reconcile). */
    public function retryRefund(Order $order): Order
    {
        return DB::transaction(function () use ($order) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($order->status !== OrderStatus::RefundPending || $order->provider_transaction_id === null || ! $order->refund_due_minor) {
                return $order;
            }

            $amount = Money::of($order->refund_due_minor, $order->currency);
            $reference = $this->gateways->forOrder($order)->refundItem($order->provider_transaction_id, $amount, '127.0.0.1');

            return $this->recordRefund($order, $amount, (string) $order->failure_reason, $reference);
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

    /**
     * Gives back a payment we cannot keep (mismatch, lost slot). At most the item price is
     * refunded (the provider charged no more). A refusal leaves the order refund_pending.
     */
    private function refundUnwanted(Order $order, CheckoutResult $result, string $reason): Order
    {
        $amount = Money::of(min(($result->paidAmount ?? $order->amount())->amount, $order->amount_minor), $order->currency);
        $order->fill([
            'provider_payment_id' => $result->paymentId,
            'provider_transaction_id' => $result->transactionId,
            'failure_reason' => $reason,
        ]);

        if ($order->appointment?->status === AppointmentStatus::PendingPayment) {
            $order->appointment->update(['status' => AppointmentStatus::Cancelled, 'cancellation_reason' => $reason, 'hold_expires_at' => null]);
        }

        try {
            if ($result->transactionId === null) {
                throw new PaymentProviderError('No transaction to refund.', 'no_transaction');
            }
            $reference = $this->gateways->forOrder($order)->refundItem($result->transactionId, $amount, (string) (request()?->ip() ?? '127.0.0.1'));
        } catch (PaymentProviderError $e) {
            Log::error('payments.refund_failed', ['order' => $order->id, 'reason' => $reason, 'code' => $e->providerCode]);
            $order->fill(['status' => OrderStatus::RefundPending, 'refund_due_minor' => $amount->amount])->save();

            return $order;
        }

        return $this->recordRefund($order, $amount, $reason, $reference);
    }

    private function recordRefund(Order $order, Money $amount, string $reason, ?string $reference): Order
    {
        Refund::create([
            'order_id' => $order->id,
            'amount_minor' => $amount->amount,
            'commission_minor' => $reason === 'slot_lost' ? $order->commission_minor : 0,
            'reason' => $reason,
            'provider_reference' => $reference,
        ]);

        $order->fill([
            'status' => OrderStatus::Refunded,
            'refunded_minor' => $amount->amount,
            'refund_due_minor' => null,
            'payout_status' => PayoutStatus::Refunded,
            'failure_reason' => $reason,
        ])->save();

        return $order;
    }
}
