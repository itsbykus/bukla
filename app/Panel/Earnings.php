<?php

namespace App\Panel;

use App\Enums\AppointmentStatus;
use App\Enums\OrderStatus;
use App\Models\Appointment;
use App\Models\Order;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;

/**
 * The money figures of the esnaf panel (spec §12), in one place so "Bugün" and "Kazançlar"
 * never disagree. Amounts are kuruş; months and days are the tenant's, not UTC.
 */
final class Earnings
{
    private const PAID = [OrderStatus::Paid, OrderStatus::PartiallyRefunded];

    public function __construct(private readonly CurrentTenant $current) {}

    /** Online sales kept by the tenant (net of refunds) + what was paid in the shop for completed appointments. */
    public function thisMonth(Tenant $tenant, ?CarbonImmutable $now = null): int
    {
        $start = $this->monthStart($tenant, $now);
        $end = $start->addMonthNoOverflow();

        return $this->current->run($tenant, function () use ($start, $end) {
            $online = Order::query()->with('refunds')
                ->whereIn('status', [...self::PAID, OrderStatus::Refunded])
                ->where('paid_at', '>=', $start)->where('paid_at', '<', $end)
                ->get()->sum(fn (Order $o) => $o->tenantShareMinor());

            $inShop = Appointment::query()->with('order')
                ->where('status', AppointmentStatus::Completed)->whereNull('customer_package_id')
                ->where('starts_at', '>=', $start)->where('starts_at', '<', $end)
                ->get()->sum(fn (Appointment $a) => max(0, $a->price_minor - ($a->order && in_array($a->order->status, self::PAID, true) ? $a->order->amount_minor : 0)));

            return (int) ($online + $inShop);
        });
    }

    /** "Hesaba geçecek": paid, still held at the provider. */
    public function awaitingPayout(Tenant $tenant): int
    {
        return $this->current->run($tenant, fn () => (int) Order::query()->awaitingPayout()->with('refunds')->get()->sum(fn (Order $o) => $o->tenantShareMinor()));
    }

    /** "Aktarıldı": released to the tenant's IBAN, since $from (approval time) or ever. */
    public function paidOut(Tenant $tenant, ?CarbonImmutable $from = null): int
    {
        return $this->current->run($tenant, fn () => (int) Order::query()->paidOut()->with('refunds')
            ->when($from, fn ($q) => $q->where('payout_approved_at', '>=', $from))
            ->get()->sum(fn (Order $o) => $o->tenantShareMinor()));
    }

    /** No-shows among the last 90 days' finished appointments, as a whole percent; null without any. */
    public function noShowRate(Tenant $tenant, ?CarbonImmutable $now = null): ?int
    {
        $now ??= CarbonImmutable::now();

        return $this->current->run($tenant, function () use ($now) {
            $counts = Appointment::query()
                ->whereIn('status', [AppointmentStatus::Completed, AppointmentStatus::NoShow])
                ->whereBetween('starts_at', [$now->subDays(90), $now])
                ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
            $noShow = (int) ($counts[AppointmentStatus::NoShow->value] ?? 0);
            $total = $noShow + (int) ($counts[AppointmentStatus::Completed->value] ?? 0);

            return $total === 0 ? null : (int) round(100 * $noShow / $total);
        });
    }

    public function monthStart(Tenant $tenant, ?CarbonImmutable $now = null): CarbonImmutable
    {
        return ($now ?? CarbonImmutable::now())->setTimezone($tenant->timezone)->startOfMonth()->utc();
    }
}
