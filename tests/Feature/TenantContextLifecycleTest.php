<?php

use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;

function dbTenantSetting(): string
{
    return DB::selectOne("select current_setting('app.tenant_id', true) as v")->v ?? '';
}

it('starts every queued job without the dispatcher tenant context', function () {
    $tenant = Tenant::factory()->create();
    app(CurrentTenant::class)->set($tenant);
    // Closures are serialized when queued, so record through the (array) cache.
    dispatch(fn () => cache()->put('seen', [app(CurrentTenant::class)->id(), dbTenantSetting()]));

    expect(cache()->get('seen'))->toBe([null, '']);
});

it('restores the dispatcher context after a sync job', function () {
    $tenant = Tenant::factory()->create();
    app(CurrentTenant::class)->set($tenant);

    dispatch(fn () => app(CurrentTenant::class)->set(Tenant::factory()->create()));

    expect(app(CurrentTenant::class)->id())->toBe($tenant->id)
        ->and(dbTenantSetting())->toBe($tenant->id);
});
