<?php

namespace App\Http\Controllers;

use App\Billing\Entitlements;
use App\Enums\Feature;
use App\Enums\OfferType;
use App\Legal\LegalDocuments;
use App\Models\Customer;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\TenantProfile;
use App\Support\BrandTokens;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** The tenant's public page: one view, two tabs (Bio default, Mağaza), switched client-side. */
final class PublicPageController
{
    public function __construct(private readonly Entitlements $entitlements) {}

    public function bio(Request $request): View
    {
        return $this->render($request, 'bio');
    }

    public function store(Request $request): View
    {
        return $this->render($request, 'store');
    }

    /**
     * "Randevularım" (Faz 4). A valid signed link (?c=customer) only fills in that customer's
     * phone; a broken or foreign signature is ignored, and the page still asks for the code.
     */
    public function myBookings(Request $request): View
    {
        /** @var Tenant $tenant */
        $tenant = $request->attributes->get('tenant');
        $prefill = $request->query('c') !== null && $request->hasValidSignature()
            ? Customer::query()->whereKey((int) $request->query('c'))->value('phone')
            : null;

        return view('public.my-bookings', $this->pageLook($tenant) + [
            'tenant' => $tenant,
            'prefillPhone' => $prefill,
            'bioUrl' => $this->url($request, $tenant, ''),
            'kvkkUrl' => $this->url($request, $tenant, '/kvkk'),
        ]);
    }

    /** The customer notice made in the tenant's name (spec §14): the tenant is the data controller. */
    public function privacy(Request $request): View
    {
        /** @var Tenant $tenant */
        $tenant = $request->attributes->get('tenant');

        return view('legal.page', [
            'title' => LegalDocuments::title('musteri-aydinlatma'),
            'version' => LegalDocuments::version('musteri-aydinlatma'),
            'text' => LegalDocuments::render('musteri-aydinlatma', LegalDocuments::tenantData($tenant), $tenant->country, $tenant->locale),
            'back' => ['name' => $tenant->name, 'url' => $this->url($request, $tenant, '')],
        ]);
    }

    /** @return array{profile: TenantProfile, themeId: ?string, theme: ?array} */
    private function pageLook(Tenant $tenant): array
    {
        $profile = TenantProfile::query()->first() ?? new TenantProfile(['headline' => $tenant->name]);
        $themes = BrandTokens::tenantThemes();
        // An unknown id (e.g. an option removed from the list) falls back to the Bukla colour.
        $themeId = isset($themes[$profile->theme_color]) && $profile->theme_color !== array_key_first($themes) ? $profile->theme_color : null;

        return ['profile' => $profile, 'themeId' => $themeId, 'theme' => $themeId ? $themes[$themeId] : null];
    }

    private function render(Request $request, string $initialView): View
    {
        /** @var Tenant $tenant */
        $tenant = $request->attributes->get('tenant');
        $offers = $this->sellable($tenant, Offer::query()->active()->orderBy('sort')->orderBy('id')->get());

        return view('public.page', $this->pageLook($tenant) + [
            'tenant' => $tenant,
            'offers' => $offers,
            'categories' => $offers->pluck('category')->filter()->unique()->values(),
            'storeCount' => $offers->count(),
            'initialView' => $initialView,
            'showBranding' => ! $this->entitlements->can($tenant, Feature::RemoveBranding),
            'bioUrl' => $this->url($request, $tenant, ''),
            'storeUrl' => $this->url($request, $tenant, '/magaza'),
            'myUrl' => $this->url($request, $tenant, '/randevularim'),
            'kvkkUrl' => $this->url($request, $tenant, '/kvkk'),
            // After the payment form: only an order of this tenant (scoped), by its unguessable id.
            'paymentOrderId' => $this->paymentOrderId($request),
        ]);
    }

    /**
     * Services always; packages and files only while they can be bought online (Faz 4).
     * Checked once per page, not per card.
     *
     * @param  Collection<int, Offer>  $offers
     * @return Collection<int, Offer>
     */
    private function sellable(Tenant $tenant, Collection $offers): Collection
    {
        $canSell = $offers->contains(fn (Offer $o) => $o->type !== OfferType::Service) && $tenant->canAcceptPayments();

        return $offers->filter(fn (Offer $offer) => $offer->type->feature() === null
            || ($canSell && $this->entitlements->can($tenant, $offer->type->feature())))->values();
    }

    private function paymentOrderId(Request $request): ?string
    {
        $id = $request->query('odeme');

        return is_string($id) && Str::isUlid($id) ? Order::query()->whereKey(strtolower($id))->value('id') : null;
    }

    /** Same host the visitor used: path form (/{slug}), or the host root on {slug}.{app_domain} and an own domain. */
    private function url(Request $request, Tenant $tenant, string $suffix): string
    {
        $onOwnHost = $request->getHost() === "{$tenant->slug}.".config('bukla.app_domain') || $request->route('customHost') !== null;

        return $onOwnHost ? ($suffix ?: '/') : "/{$tenant->slug}{$suffix}";
    }
}
