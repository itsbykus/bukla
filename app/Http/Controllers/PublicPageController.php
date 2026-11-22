<?php

namespace App\Http\Controllers;

use App\Billing\Entitlements;
use App\Enums\Feature;
use App\Models\Offer;
use App\Models\Tenant;
use App\Models\TenantProfile;
use Illuminate\Http\Request;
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

        return view('public.page', [
            'tenant' => $tenant,
            'profile' => TenantProfile::query()->first() ?? new TenantProfile(['headline' => $tenant->name]),
            'offers' => $offers,
            'categories' => $offers->pluck('category')->filter()->unique()->values(),
            'storeCount' => $offers->count(),
            'initialView' => $initialView,
            'showBranding' => ! $this->entitlements->can($tenant, Feature::RemoveBranding),
            'bioUrl' => $this->url($request, $tenant, ''),
            'storeUrl' => $this->url($request, $tenant, '/magaza'),
        ]);
    }

    /** Same host the visitor used: path form (/{slug}) or subdomain form ({slug}.{app_domain}). */
    private function url(Request $request, Tenant $tenant, string $suffix): string
    {
        $onSubdomain = $request->getHost() === "{$tenant->slug}.".config('bukla.app_domain');

        return $onSubdomain ? ($suffix ?: '/') : "/{$tenant->slug}{$suffix}";
    }
}
