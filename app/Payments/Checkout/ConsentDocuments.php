<?php

namespace App\Payments\Checkout;

use App\Legal\LegalDocuments;
use App\Models\Offer;
use App\Models\Tenant;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * The distance sales agreement and pre-information form (spec §3, §7 step 4), filled with the
 * tenant's details. Built from what is known before the hold exists, so the text shown to the
 * customer and the copy stored on the order are byte for byte the same.
 */
final class ConsentDocuments
{
    /** $startsAtUtc is null for a package or a digital file (no appointment). */
    public function render(Tenant $tenant, Offer $offer, ?CarbonImmutable $startsAtUtc, Money $amountNow): string
    {
        $locale = 'tr';
        $total = Money::of($offer->price_minor, $offer->currency);
        $local = $startsAtUtc?->setTimezone($tenant->timezone)->locale($locale);

        $data = LegalDocuments::tenantData($tenant) + [
            'platform' => config('bukla.name'),
            'service' => $offer->name,
            'when' => $local ? $local->localFormat('full_date').', '.$local->localFormat('time') : null,
            'kind' => $offer->type->value,
            'sessions' => $offer->session_count,
            'validityDays' => $offer->validity_days,
            'renewalNoticeDays' => config('memberships.renewal_notice_days'),
            'total' => $total->format($locale),
            'amountNow' => $amountNow->format($locale),
            'remainder' => $amountNow->amount < $total->amount ? $total->subtract($amountNow)->format($locale) : null,
        ];

        return LegalDocuments::render('mesafeli-satis', $data, $tenant->country, $locale)."\n\n"
            .LegalDocuments::render('on-bilgilendirme', $data, $tenant->country, $locale);
    }

    /** Stored on the order next to the copy of the text. */
    public function version(): string
    {
        return LegalDocuments::version('mesafeli-satis').'+'.LegalDocuments::version('on-bilgilendirme');
    }
}
