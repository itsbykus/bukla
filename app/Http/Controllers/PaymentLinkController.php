<?php

namespace App\Http\Controllers;

use App\Enums\OfferType;
use App\Models\Customer;
use App\Models\Offer;
use App\Models\Tenant;
use App\Models\TenantProfile;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "{slug}.{app_domain}/ode/{offer}?c=…" (Faz 7): a signed link the esnaf sent, or a membership renewal link.
 * The signature fixes who pays for what; services are booked with a time, never paid by link.
 */
final class PaymentLinkController
{
    public function __invoke(Request $request, string $slug, int $offer): View
    {
        /** @var Tenant $tenant */
        $tenant = $request->attributes->get('tenant');
        $item = Offer::query()->whereKey($offer)->where('type', '!=', OfferType::Service->value)->firstOrFail();
        $customer = Customer::query()->whereKey((int) $request->query('c'))->firstOrFail();

        return view('public.pay', [
            'tenant' => $tenant,
            'profile' => TenantProfile::query()->first(),
            'offer' => $item,
            'customer' => $customer,
        ]);
    }
}
