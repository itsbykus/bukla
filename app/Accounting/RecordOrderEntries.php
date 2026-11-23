<?php

namespace App\Accounting;

use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Refund;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;

/**
 * Platform sales into the books (spec §12): a paid order is income (what the customer paid)
 * and an expense (the platform's fee); each refund writes the same two lines as minus amounts.
 * Runs from model events, inside the order's tenant; a unique index makes every line once.
 */
final class RecordOrderEntries
{
    public function __construct(private readonly CurrentTenant $current) {}

    public function paid(Order $order): void
    {
        $this->write($order, null, CarbonImmutable::parse($order->paid_at), $order->amount_minor, $order->commission_minor);
    }

    public function refunded(Order $order, Refund $refund): void
    {
        // A payment we never kept (amount mismatch) was never booked: nothing to take back.
        $booked = LedgerEntry::query()->where('order_id', $order->id)->whereNull('refund_id')->where('source', 'auto')->exists();
        if ($booked) {
            $this->write($order, $refund->id, CarbonImmutable::parse($refund->created_at), -$refund->amount_minor, -$refund->commission_minor);
        }
    }

    private function write(Order $order, ?int $refundId, CarbonImmutable $at, int $income, int $fee): void
    {
        $tenant = Tenant::query()->findOrFail($order->tenant_id);
        $day = $at->setTimezone($tenant->timezone)->format('Y-m-d');
        $row = fn (string $type, string $category, int $amount) => [
            'tenant_id' => $tenant->id, 'occurred_on' => $day, 'type' => $type, 'category' => $category, 'amount_minor' => $amount,
            'order_id' => $order->id, 'refund_id' => $refundId, 'source' => 'auto', 'created_at' => now(), 'updated_at' => now(),
        ];

        LedgerEntry::query()->insertOrIgnore(array_values(array_filter([
            $row('income', 'sales', $income),
            $fee !== 0 ? $row('expense', 'platform_fee', $fee) : null,
        ])));
    }
}
