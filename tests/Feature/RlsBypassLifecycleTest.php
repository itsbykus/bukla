<?php

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use App\Tenancy\Middleware\BypassRls;
use App\Tenancy\Rls;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Livewire\Drawer\Utils;

function bypassSetting(): string
{
    return DB::selectOne("select current_setting('app.bypass_rls', true) as v")->v ?? '';
}

function superadminRequest(): Request
{
    $request = Request::create('/admin');
    $request->setUserResolver(fn () => User::factory()->make(['is_superadmin' => true]));

    return $request;
}

// I1: Livewire re-runs persistent middleware with a no-op destination and runs
// the component afterwards, so the bypass must outlive the middleware pipeline.
it('keeps the admin bypass on after the Livewire persistent middleware pipeline', function () {
    Utils::applyMiddleware(superadminRequest(), [BypassRls::class]);

    expect(bypassSetting())->toBe('on');
});

it('turns the admin bypass off when the request terminates', function () {
    $middleware = app(BypassRls::class);
    $request = superadminRequest();
    $response = $middleware->handle($request, fn () => response('ok'));

    $middleware->terminate($request, $response);

    expect(bypassSetting())->toBe('off');
});

// Defense in depth: a bypass left on by an earlier request on a reused connection
// (skipped terminate, persistent connection) must never reach an esnaf request.
it('turns a leftover bypass off when an esnaf panel request sets its tenant', function () {
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    $owner->tenants()->attach($tenant, ['role' => 'owner']);
    Rls::setBypass(true);

    $this->actingAs($owner)->get("/panel/{$tenant->slug}")->assertOk();

    expect(bypassSetting())->toBe('off');
});

// I4: jobs never inherit the dispatcher's bypass.
it('starts a sync job without the dispatcher bypass and restores it afterwards', function () {
    Rls::bypass(function () {
        dispatch(fn () => cache()->put('job_bypass', bypassSetting()));

        expect(bypassSetting())->toBe('on');
    });

    expect(cache()->get('job_bypass'))->toBe('off');
});

it('does not let a job leak its bypass to the dispatcher', function () {
    $tenant = Tenant::factory()->create();
    app(CurrentTenant::class)->set($tenant);

    dispatch(fn () => Rls::setBypass(true));

    expect(bypassSetting())->not->toBe('on');
});
