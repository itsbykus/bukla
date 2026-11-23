<?php

namespace App\Memberships;

use App\Enums\TenantStatus;
use App\Messaging\CustomerMessenger;
use App\Messaging\MessageKind;
use App\Models\CustomerMessage;
use App\Models\CustomerPackage;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;

/**
 * Daily (spec §5, user decision 2026-11-23): a membership month ending within
 * config('memberships.renewal_notice_days') sends the customer one renewal link. Skipped when
 * the next month is already paid, the customer stopped reminders, or the plan/offer no longer sells it.
 */
final class SendRenewalReminders
{
    public function __construct(private readonly CurrentTenant $current) {}

    public function handle(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $sent = 0;

        Tenant::query()->where('status', TenantStatus::Active)->each(function (Tenant $tenant) use ($now, &$sent) {
            $sent += $this->current->run($tenant, fn () => $this->forTenant($tenant, $now));
        });

        return $sent;
    }

    private function forTenant(Tenant $tenant, CarbonImmutable $now): int
    {
        $ending = CustomerPackage::query()->with(['offer', 'customer'])
            ->whereNotNull('starts_at')->whereNull('renewal_stopped_at')
            ->where('expires_at', '>', $now)->where('expires_at', '<=', $now->addDays((int) config('memberships.renewal_notice_days')))
            ->get();

        $sent = 0;
        foreach ($ending as $period) {
            $renewed = CustomerPackage::query()->where('customer_id', $period->customer_id)->where('offer_id', $period->offer_id)
                ->where('expires_at', '>', $period->expires_at)->exists();
            $key = "renewal:{$period->id}";
            if ($renewed || ! $period->offer->isPurchasable() || CustomerMessage::query()->where('dedupe_key', $key)->exists()) {
                continue;
            }

            $end = $period->expires_at->setTimezone($tenant->timezone)->locale($tenant->locale);
            CustomerMessenger::dispatch(MessageKind::MembershipRenewal, $period->customer, [
                (string) $period->customer->name, $period->offer->name, $end->translatedFormat('j F'),
                $period->customer->paymentLinkUrl($tenant, $period->offer),
            ], dedupeKey: $key);
            $sent++;
        }

        return $sent;
    }
}
