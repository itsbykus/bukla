<?php

namespace App\Payments\Checkout;

use App\Enums\MembershipRole;
use App\Models\Offer;
use App\Models\PayoutProfile;
use App\Models\Tenant;
use App\Models\TenantProfile;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * The distance sales agreement and pre-information form (spec §3, §7 step 4), filled with the
 * tenant's details. Built from what is known before the hold exists, so the text shown to the
 * customer and the copy stored on the order are byte for byte the same. Draft until Faz 8.
 */
final class ConsentDocuments
{
    /** $startsAtUtc is null for a package or a digital file (no appointment). */
    public function render(Tenant $tenant, Offer $offer, ?CarbonImmutable $startsAtUtc, Money $amountNow): string
    {
        $payout = PayoutProfile::query()->first();
        $profile = TenantProfile::query()->first();
        $locale = 'tr';
        $total = Money::of($offer->price_minor, $offer->currency);
        $local = $startsAtUtc?->setTimezone($tenant->timezone)->locale($locale);

        $data = [
            'platform' => config('bukla.name'),
            'seller' => [
                'name' => $payout?->legal_company_title ?: $this->sellerName($tenant->name, trim("{$payout?->contact_name} {$payout?->contact_surname}")),
                'address' => $payout?->address ?? $profile?->address ?? '-',
                'phone' => $profile?->whatsapp_phone ?? $payout?->gsm_number ?? '-',
                // No marketplace profile (own payment account): the owner's login e-mail.
                'email' => $payout?->email ?? $tenant->users()->wherePivot('role', MembershipRole::Owner->value)->value('email') ?? '-',
            ],
            'service' => $offer->name,
            'when' => $local ? $local->translatedFormat('j F Y l').', '.$local->format('H.i') : null,
            'kind' => $offer->type->value,
            'sessions' => $offer->session_count,
            'validityDays' => $offer->validity_days,
            'total' => $total->format($locale),
            'amountNow' => $amountNow->format($locale),
            'remainder' => $amountNow->amount < $total->amount ? $total->subtract($amountNow)->format($locale) : null,
        ];

        return trim(view('legal.tr.mesafeli-satis', $data)->render())."\n\n".trim(view('legal.tr.on-bilgilendirme', $data)->render());
    }

    /** "Ayşe Kuaför (Ayşe Yılmaz)": the business name with the person who is the seller. */
    private function sellerName(string $business, string $person): string
    {
        return $person === '' || $person === $business ? $business : "{$business} ({$person})";
    }
}
