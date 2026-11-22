<?php

namespace App\Http\Controllers;

use App\Billing\Entitlements;
use App\Enums\Feature;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\TenantProfile;
use App\Support\BrandTokens;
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

    private function render(Request $request, string $initialView): View
    {
        /** @var Tenant $tenant */
        $tenant = $request->attributes->get('tenant');
        $offers = Offer::query()->active()->orderBy('sort')->orderBy('id')->get();
        $profile = TenantProfile::query()->first() ?? new TenantProfile(['headline' => $tenant->name]);
        $themes = BrandTokens::tenantThemes();
        // An unknown id (e.g. an option removed from the list) falls back to the Bukla colour.
        $themeId = isset($themes[$profile->theme_color]) && $profile->theme_color !== array_key_first($themes) ? $profile->theme_color : null;

        return view('public.page', [
            'tenant' => $tenant,
            'profile' => $profile,
            'themeId' => $themeId,
            'theme' => $themeId ? $themes[$themeId] : null,
            'offers' => $offers,
            'categories' => $offers->pluck('category')->filter()->unique()->values(),
            'storeCount' => $offers->count(),
            'initialView' => $initialView,
            'showBranding' => ! $this->entitlements->can($tenant, Feature::RemoveBranding),
            'bioUrl' => $this->url($request, $tenant, ''),
            'storeUrl' => $this->url($request, $tenant, '/magaza'),
            // After the payment form: only an order of this tenant (scoped), by its unguessable id.
            'paymentOrderId' => $this->paymentOrderId($request),
        ]);
    }

    private function paymentOrderId(Request $request): ?string
    {
        $id = $request->query('odeme');

        return is_string($id) && Str::isUlid($id) ? Order::query()->whereKey(strtolower($id))->value('id') : null;
    }

    /** Same host the visitor used: path form (/{slug}) or subdomain form ({slug}.{app_domain}). */
    private function url(Request $request, Tenant $tenant, string $suffix): string
    {
        $onSubdomain = $request->getHost() === "{$tenant->slug}.".config('bukla.app_domain');

        return $onSubdomain ? ($suffix ?: '/') : "/{$tenant->slug}{$suffix}";
    }
}
