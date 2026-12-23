<?php

use App\Models\Offer;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use App\Tenancy\Rls;

it('opens the Bio view by default with the tenant name', function () {
    publicTenant();

    $this->get(tenantUrl('kadirberber'))->assertOk()
        ->assertSee('Kadir Berber')->assertSee('Usta eller, sakin salon.')
        ->assertSee('data-initial-view="bio"', false);
});

it('opens the store view at {slug}.{app_domain}/magaza', function () {
    publicTenant(offers: 2);

    $this->get(tenantUrl('kadirberber', '/magaza'))->assertOk()->assertSee('data-initial-view="store"', false);
});

it('moves the old path form to the subdomain, lowercase and with its query', function () {
    publicTenant();

    $this->get('/KadirBerber/magaza?x=1')->assertRedirect(tenantUrl('kadirberber', '/magaza?x=1'))->assertStatus(301);
    $this->get('/kadirberber')->assertRedirect(tenantUrl('kadirberber'))->assertStatus(301);
    $this->get('/kadirberber/kvkk')->assertRedirect(tenantUrl('kadirberber', '/kvkk'));
});

it('returns 404 for unknown and suspended tenants', function () {
    publicTenant(['status' => 'suspended']);

    $this->get(tenantUrl('yok-boyle-biri'))->assertNotFound();
    $this->get(tenantUrl('kadirberber'))->assertNotFound();
});

it('never hijacks our own routes or reserved words', function () {
    $this->get('/admin/login')->assertOk()->assertSee('fi-simple-layout', false);
    $this->get('/panel/login')->assertOk()->assertSee('fi-simple-layout', false);
    $this->get('/up')->assertOk();
    $this->get('/destek')->assertNotFound();
    $this->get(tenantUrl('admin'))->assertNotFound();
    $this->get(tenantUrl('www'))->assertNotFound();
});

it('hides the store switch without active offers and counts them otherwise', function () {
    publicTenant();
    $this->get(tenantUrl('kadirberber'))->assertDontSee('Mağaza ·');

    app(CurrentTenant::class)->run(Tenant::where('slug', 'kadirberber')->sole(), function () {
        Offer::factory()->count(3)->create();
        Offer::factory()->create(['is_active' => false, 'name' => 'Gizli Hizmet']);
    });

    $this->get(tenantUrl('kadirberber'))->assertSee('Mağaza · 3')->assertDontSee('Gizli Hizmet');
});

it('shows prices the Bukla way and never another tenant\'s offers', function () {
    $tenant = publicTenant();
    app(CurrentTenant::class)->run($tenant, fn () => Offer::factory()->create(['name' => 'Saç Kesimi', 'price_minor' => 40000]));
    [$other] = bookingFixture(['slug' => 'baska']);
    app(CurrentTenant::class)->run($other, fn () => Offer::factory()->create(['name' => 'Başkasının Hizmeti']));

    $this->get(tenantUrl('kadirberber', '/magaza'))->assertSee('Saç Kesimi')->assertSee('₺400')->assertDontSee('Başkasının Hizmeti');
});

it('serves the same page on the tenant subdomain', function () {
    publicTenant(offers: 1);
    $host = 'http://kadirberber.'.config('bukla.app_domain');

    $this->get("{$host}/")->assertOk()->assertSee('data-initial-view="bio"', false)->assertSee('Kadir Berber');
    $this->get("{$host}/magaza")->assertOk()->assertSee('data-initial-view="store"', false);
});

it('shows "bukla ile oluşturuldu" only on the starter plan', function () {
    publicTenant(['plan_code' => 'baslangic']);
    $this->get(tenantUrl('kadirberber'))->assertSee('bukla ile oluşturuldu');

    Tenant::where('slug', 'kadirberber')->update(['plan_code' => 'standart']);
    $this->get(tenantUrl('kadirberber'))->assertDontSee('bukla ile oluşturuldu');
});

it('leaves no RLS bypass or foreign tenant context behind for the page', function () {
    $tenant = publicTenant();
    Rls::setBypass(true);

    $this->get(tenantUrl('kadirberber'))->assertOk();

    expect(Rls::isBypassed())->toBeFalse()
        ->and(app(CurrentTenant::class)->id())->toBe($tenant->id);
});

// Blade directives inside component attributes are not compiled; they must never reach the browser.
it('sends no uncompiled Blade directives to the browser', function () {
    $tenant = publicTenant(offers: 1);
    app(CurrentTenant::class)->run($tenant, fn () => Offer::query()->update(['category' => 'Kesim']));

    $this->get(tenantUrl('kadirberber', '/magaza'))->assertOk()->assertDontSee('@js(', false)->assertDontSee('@php', false);
});
