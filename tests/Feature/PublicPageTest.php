<?php

use App\Models\Offer;
use App\Models\Tenant;
use App\Models\TenantProfile;
use App\Tenancy\CurrentTenant;
use App\Tenancy\Rls;

function publicTenant(array $attributes = [], int $offers = 0): Tenant
{
    [$tenant] = bookingFixture($attributes + ['name' => 'Kadir Berber', 'slug' => 'kadirberber']);
    app(CurrentTenant::class)->run($tenant, function () use ($offers) {
        Offer::query()->delete();
        Offer::factory()->count($offers)->create();
        TenantProfile::create(['headline' => 'Moda, Kadıköy', 'bio' => 'Usta eller, sakin salon.']);
    });

    return $tenant;
}

it('opens the Bio view by default with the tenant name', function () {
    publicTenant();

    $this->get('/kadirberber')->assertOk()
        ->assertSee('Kadir Berber')->assertSee('Usta eller, sakin salon.')
        ->assertSee('data-initial-view="bio"', false);
});

it('opens the store view at /{slug}/magaza', function () {
    publicTenant(offers: 2);

    $this->get('/kadirberber/magaza')->assertOk()->assertSee('data-initial-view="store"', false);
});

it('redirects an uppercase slug to lowercase', function () {
    publicTenant();

    $this->get('/KadirBerber/magaza')->assertRedirect('/kadirberber/magaza')->assertStatus(301);
});

it('returns 404 for unknown and suspended tenants', function () {
    publicTenant(['status' => 'suspended']);

    $this->get('/yok-boyle-biri')->assertNotFound();
    $this->get('/kadirberber')->assertNotFound();
});

it('never hijacks our own routes or reserved words', function () {
    $this->get('/admin/login')->assertOk()->assertSee('fi-simple-layout', false);
    $this->get('/panel/login')->assertOk()->assertSee('fi-simple-layout', false);
    $this->get('/up')->assertOk();
    $this->get('/destek')->assertNotFound();
});

it('hides the store switch without active offers and counts them otherwise', function () {
    publicTenant();
    $this->get('/kadirberber')->assertDontSee('Mağaza ·');

    app(CurrentTenant::class)->run(Tenant::where('slug', 'kadirberber')->sole(), function () {
        Offer::factory()->count(3)->create();
        Offer::factory()->create(['is_active' => false, 'name' => 'Gizli Hizmet']);
    });

    $this->get('/kadirberber')->assertSee('Mağaza · 3')->assertDontSee('Gizli Hizmet');
});

it('shows prices the Bukla way and never another tenant\'s offers', function () {
    $tenant = publicTenant();
    app(CurrentTenant::class)->run($tenant, fn () => Offer::factory()->create(['name' => 'Saç Kesimi', 'price_minor' => 40000]));
    [$other] = bookingFixture(['slug' => 'baska']);
    app(CurrentTenant::class)->run($other, fn () => Offer::factory()->create(['name' => 'Başkasının Hizmeti']));

    $this->get('/kadirberber/magaza')->assertSee('Saç Kesimi')->assertSee('₺400')->assertDontSee('Başkasının Hizmeti');
});

it('serves the same page on the tenant subdomain', function () {
    publicTenant(offers: 1);
    $host = 'http://kadirberber.'.config('bukla.app_domain');

    $this->get("{$host}/")->assertOk()->assertSee('data-initial-view="bio"', false)->assertSee('Kadir Berber');
    $this->get("{$host}/magaza")->assertOk()->assertSee('data-initial-view="store"', false);
});

it('shows "bukla ile oluşturuldu" only on the starter plan', function () {
    publicTenant(['plan_code' => 'baslangic']);
    $this->get('/kadirberber')->assertSee('bukla ile oluşturuldu');

    Tenant::where('slug', 'kadirberber')->update(['plan_code' => 'standart']);
    $this->get('/kadirberber')->assertDontSee('bukla ile oluşturuldu');
});

it('leaves no RLS bypass or foreign tenant context behind for the page', function () {
    $tenant = publicTenant();
    Rls::setBypass(true);

    $this->get('/kadirberber')->assertOk();

    expect(Rls::isBypassed())->toBeFalse()
        ->and(app(CurrentTenant::class)->id())->toBe($tenant->id);
});

// Blade directives inside component attributes are not compiled; they must never reach the browser.
it('sends no uncompiled Blade directives to the browser', function () {
    $tenant = publicTenant(offers: 1);
    app(CurrentTenant::class)->run($tenant, fn () => Offer::query()->update(['category' => 'Kesim']));

    $this->get('/kadirberber/magaza')->assertOk()->assertDontSee('@js(', false)->assertDontSee('@php', false);
});
