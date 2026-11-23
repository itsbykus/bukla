<?php

namespace App\Payments;

use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Models\Order;
use App\Models\Refund;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Refunds all or part of a paid order through the provider (spec §7 "İade"). The platform
 * commission goes back in the same proportion; the last refund returns whatever is left of
 * it, so the parts always add up. Nothing is written if the provider refuses.
 */
final class RefundOrder
{
    public function __construct(private readonly PaymentGateways $gateways) {}

    public function handle(Order $order, ?Money $amount, string $reason, string $ip = '127.0.0.1'): Refund
    {
        return DB::transaction(function () use ($order, $amount, $reason, $ip) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            if (! in_array($order->status, [OrderStatus::Paid, OrderStatus::PartiallyRefunded], true) || $order->provider_transaction_id === null) {
                throw new InvalidArgumentException("Order {$order->id} has nothing to refund.");
            }

            $left = $order->amount_minor - $order->refunded_minor;
            $amount ??= Money::of($left, $order->currency);
            if ($amount->amount <= 0 || $amount->amount > $left) {
                throw new InvalidArgumentException("Refund of {$amount->amount} exceeds what is left ({$left}).");
            }

            $reference = $this->gateways->forOrder($order)->refundItem($order->provider_transaction_id, $amount, $ip);

            $commissionBack = $amount->amount === $left
                ? $order->commission_minor - (int) $order->refunds()->sum('commission_minor')
                : intdiv($order->commission_minor * $amount->amount * 2 + $order->amount_minor, $order->amount_minor * 2);

            $refund = Refund::create([
                'order_id' => $order->id,
                'amount_minor' => $amount->amount,
                'commission_minor' => $commissionBack,
                'reason' => $reason,
                'provider_reference' => $reference,
            ]);

            $refunded = $order->refunded_minor + $amount->amount;
            $order->update([
                'refunded_minor' => $refunded,
                'status' => $refunded === $order->amount_minor ? OrderStatus::Refunded : OrderStatus::PartiallyRefunded,
                'payout_status' => $refunded === $order->amount_minor ? PayoutStatus::Refunded : $order->payout_status,
            ]);

            return $refund;
        });
    }
}
