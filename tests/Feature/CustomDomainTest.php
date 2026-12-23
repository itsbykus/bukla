<?php

use App\Domains\DnsResolver;
use App\Domains\FakeDnsResolver;
use App\Domains\VerifyDomain;
use App\Filament\Esnaf\Pages\DomainSettings;
use App\Filament\Esnaf\Pages\Today;
use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\UniqueConstraintViolationException;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->dns = new FakeDnsResolver;
    app()->instance(DnsResolver::class, $this->dns);
});

/** A Standart tenant ("Kadir Berber") signed in to the panel. */
function domainTenant(string $plan = 'standart'): Tenant
{
    [$tenant] = bookingFixture(['plan_code' => $plan, 'name' => 'Kadir Berber', 'slug' => 'kadirberber']);
    actAsEsnafFor($tenant);

    return $tenant;
}

function verifiedDomain(Tenant $tenant, string $domain = 'salon.example.com'): TenantDomain
{
    return app(CurrentTenant::class)->run($tenant, fn () => TenantDomain::create(['domain' => $domain, 'token' => str_repeat('a', 32), 'verified_at' => now()]));
}

it('adds, verifies and serves a custom domain', function () {
    $tenant = domainTenant();

    livewire(DomainSettings::class)->fillForm(['domain' => 'https://Salon.Example.com/'])->call('save')->assertHasNoFormErrors();
    $domain = TenantDomain::sole();
    expect($domain->domain)->toBe('salon.example.com')->and($domain->token)->toHaveLength(32)->and($domain->verified_at)->toBeNull();

    livewire(DomainSettings::class)
        ->assertSee('_bukla.salon.example.com')->assertSee("bukla-dogrulama={$domain->token}")->assertSee(config('bukla.custom_domain_target'))
        ->call('verify')->assertNotified(__('domains.not_verified'));
    expect($domain->fresh()->verified_at)->toBeNull();

    $this->dns->set('_bukla.salon.example.com', ['bukla-dogrulama=yanlis', "bukla-dogrulama={$domain->token}"]);
    livewire(DomainSettings::class)->call('verify')->assertNotified(__('domains.verified'));
    expect($domain->fresh()->verified_at)->not->toBeNull();

    app(CurrentTenant::class)->clear();
    $this->get('http://salon.example.com/')->assertOk()->assertSee('Kadir Berber');
    $this->get('http://salon.example.com/magaza')->assertOk()->assertSee('Kadir Berber');
    $this->get('http://salon.example.com/randevularim')->assertOk();
});

it('refuses a domain that belongs to someone else or to the platform', function () {
    [$other] = bookingFixture(['plan_code' => 'standart']);
    verifiedDomain($other, 'taken.example.com');
    domainTenant();

    $appDomain = config('bukla.app_domain');
    foreach (['taken.example.com', $appDomain, "x.{$appDomain}", config('bukla.site_domain'), 'localhost', '10.0.0.1', 'bad domain', 'nodot'] as $input) {
        livewire(DomainSettings::class)->fillForm(['domain' => $input])->call('save')->assertHasFormErrors(['domain']);
    }
    expect(app(CurrentTenant::class)->run($other, fn () => TenantDomain::count()))->toBe(1);
});

it('lets an unverified claim never lock the real owner out', function () {
    [$squatter] = bookingFixture(['plan_code' => 'standart']);
    $claim = app(CurrentTenant::class)->run($squatter, fn () => TenantDomain::create(['domain' => 'salon.example.com', 'token' => str_repeat('s', 32)]));
    domainTenant();

    livewire(DomainSettings::class)->fillForm(['domain' => 'salon.example.com'])->call('save')->assertHasNoFormErrors();
    $mine = TenantDomain::sole();
    $this->dns->set('_bukla.salon.example.com', ["bukla-dogrulama={$mine->token}", 'bukla-dogrulama='.str_repeat('s', 32)]);
    livewire(DomainSettings::class)->call('verify')->assertNotified(__('domains.verified'));

    // Both records published, but the name is already proven by someone else.
    expect(fn () => app(CurrentTenant::class)->run($squatter, fn () => app(VerifyDomain::class)->handle($claim)))
        ->toThrow(UniqueConstraintViolationException::class);
    expect(app(CurrentTenant::class)->run($squatter, fn () => $claim->fresh()->verified_at))->toBeNull();
});

it('stops serving a verified domain after three daily checks miss its record', function () {
    $tenant = domainTenant();
    $domain = verifiedDomain($tenant);
    app(CurrentTenant::class)->clear();

    app(VerifyDomain::class)->recheckAll();
    app(VerifyDomain::class)->recheckAll();
    expect(TenantDomain::servedTenant('salon.example.com')?->id)->toBe($tenant->id);

    $this->dns->set('_bukla.salon.example.com', ['bukla-dogrulama='.str_repeat('a', 32)]);
    app(VerifyDomain::class)->recheckAll();
    expect(app(CurrentTenant::class)->run($tenant, fn () => $domain->fresh()->failed_checks))->toBe(0);

    $this->dns->set('_bukla.salon.example.com', []);
    foreach (range(1, VerifyDomain::MAX_FAILED_CHECKS) as $_) {
        app(VerifyDomain::class)->recheckAll();
    }
    expect(TenantDomain::servedTenant('salon.example.com'))->toBeNull()
        ->and(app(CurrentTenant::class)->run($tenant, fn () => $domain->fresh()->verified_at))->toBeNull();
});

it('starts over when the domain is changed', function () {
    $tenant = domainTenant();
    verifiedDomain($tenant);

    livewire(DomainSettings::class)->fillForm(['domain' => 'yeni.example.com'])->call('save')->assertHasNoFormErrors();

    $domain = TenantDomain::sole();
    expect($domain->domain)->toBe('yeni.example.com')->and($domain->verified_at)->toBeNull()->and($domain->token)->not->toBe(str_repeat('a', 32));
});

it('answers the TLS ask only for verified and entitled domains', function () {
    $tenant = domainTenant();
    verifiedDomain($tenant);
    app(CurrentTenant::class)->run($tenant, fn () => TenantDomain::query()->update(['verified_at' => now()]));
    [$unverified] = bookingFixture(['plan_code' => 'standart']);
    app(CurrentTenant::class)->run($unverified, fn () => TenantDomain::create(['domain' => 'bekleyen.example.com', 'token' => str_repeat('b', 32)]));
    app(CurrentTenant::class)->clear();
    $appDomain = config('bukla.app_domain');

    $this->get('/internal/tls-izni?domain=salon.example.com')->assertOk();
    $this->get('/internal/tls-izni?domain=SALON.example.com')->assertOk();
    $this->get('/internal/tls-izni?domain=bekleyen.example.com')->assertNotFound();
    $this->get('/internal/tls-izni?domain=yok.example.com')->assertNotFound();
    $this->get("/internal/tls-izni?domain=kadirberber.{$appDomain}")->assertOk();
    $this->get("/internal/tls-izni?domain=olmayan.{$appDomain}")->assertNotFound();
    $this->get('/internal/tls-izni')->assertNotFound();

    $tenant->changePlan('baslangic');
    $this->get('/internal/tls-izni?domain=salon.example.com')->assertNotFound();

    // Anyone but the proxy on this host is refused.
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->get('/internal/tls-izni?domain=kadirberber.'.$appDomain)->assertForbidden();
});

it('stops serving the domain after a downgrade', function () {
    $tenant = domainTenant();
    verifiedDomain($tenant);
    $tenant->changePlan('baslangic');
    app(CurrentTenant::class)->clear();

    $this->get('http://salon.example.com/')->assertNotFound();
    $this->get(tenantUrl('kadirberber'))->assertOk()->assertSee('Kadir Berber');
});

it('keeps the page closed on Başlangıç', function () {
    domainTenant('baslangic');

    expect(DomainSettings::canAccess())->toBeFalse();
});

it('shows the custom domain on the Bugün screen', function () {
    $tenant = domainTenant();
    verifiedDomain($tenant);

    $this->get(Today::getUrl(tenant: $tenant))->assertOk()->assertSee('https://salon.example.com');
});

it('lets the TLS ask allow-list name the proxy network as a subnet', function () {
    // The proxy's container IP changes on restart; the Docker network subnet does not (final review I6).
    config(['bukla.tls_ask_ips' => ['127.0.0.1', '10.0.1.0/24']]);
    domainTenant();
    $host = 'kadirberber.'.config('bukla.app_domain');

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.7'])->get("/internal/tls-izni?domain={$host}")->assertOk();
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.2.7'])->get("/internal/tls-izni?domain={$host}")->assertForbidden();
});
