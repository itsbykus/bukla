<?php

use App\Customers\PhoneVerification;
use App\Enums\TenantStatus;
use App\Legal\LegalDocuments;
use App\Livewire\BookingSheet;
use App\Tenancy\CurrentTenant;
use App\Tenancy\SlugGenerator;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

it('shows every platform document with its version', function () {
    foreach (LegalDocuments::keys('platform') as $key) {
        $this->get(route('legal.show', $key))->assertOk()
            ->assertSee(LegalDocuments::title($key))
            ->assertSee(LegalDocuments::version($key));
    }

    expect(LegalDocuments::keys('platform'))->toEqualCanonicalizing(['kullanim-sartlari', 'aydinlatma', 'veri-isleme', 'cerez']);
    $this->get('/yasal/mesafeli-satis')->assertNotFound();
    $this->get('/yasal/yok')->assertNotFound();
});

it('fills the customer notice with the tenant\'s details', function () {
    publicTenant();

    $this->get(tenantUrl('kadirberber', '/kvkk'))->assertOk()
        ->assertSee('Kadir Berber')->assertSee('veri sorumlusu')
        ->assertSee(LegalDocuments::version('musteri-aydinlatma'));
});

it('hides the customer notice of a suspended tenant', function () {
    publicTenant()->changeStatus(TenantStatus::Suspended);

    $this->get(tenantUrl('kadirberber', '/kvkk'))->assertNotFound();
});

it('marks drafts', function () {
    config(['legal.draft' => true]);
    expect(LegalDocuments::render('aydinlatma'))->toStartWith(__('legal.draft_banner'));

    config(['legal.draft' => false]);
    expect(LegalDocuments::render('aydinlatma'))->not->toStartWith(__('legal.draft_banner'));
});

it('falls back to TR/tr', function () {
    expect(LegalDocuments::render('aydinlatma', [], 'DE', 'tr'))->toBe(LegalDocuments::render('aydinlatma'));
});

it('marks a legal text shown in Turkish on an English page', function () {
    publicTenant()->update(['locale' => 'en']);

    $this->get(tenantUrl('kadirberber', '/kvkk'))->assertOk()
        ->assertSee('This text is available in Turkish only.')->assertSee('veri sorumlusu');
    expect(LegalDocuments::render('aydinlatma'))->not->toContain('This text is available in Turkish only.');
});

it('refuses an unknown document', function () {
    LegalDocuments::render('yok');
})->throws(InvalidArgumentException::class);

it('links the notices from public pages', function () {
    publicTenant();
    $cookies = tenantUrl('kadirberber', '/yasal/cerez'); // host-less routes keep the visitor's host

    $this->get(tenantUrl('kadirberber'))->assertOk()->assertSee('href="/kvkk"', false)->assertSee('href="'.$cookies.'"', false);
    $this->get(tenantUrl('kadirberber', '/randevularim'))->assertOk()->assertSee('href="/kvkk"', false)->assertSee('href="'.$cookies.'"', false);
});

it('links the customer notice from the booking details step, free bookings too', function () {
    Carbon::setTestNow('2027-01-04 06:00:00');
    [$tenant, , $offer] = bookingFixture();
    app(CurrentTenant::class)->clear();

    Livewire::test(BookingSheet::class, ['tenantId' => $tenant->id])->call('openFor', $offer->id)
        ->set('time', '10:00')->call('next')->assertSet('step', 'details')
        ->assertSee(route('public.kvkk', $tenant->slug))->assertSee(__('booking.privacy_link'));
    Carbon::setTestNow();
});

it('sets only allowed cookies on public pages', function () {
    publicTenant(offers: 1);
    $allowed = array_keys(LegalDocuments::cookies());

    expect($allowed)->toContain(PhoneVerification::COOKIE, config('session.cookie'), 'XSRF-TOKEN');
    foreach (['/kadirberber', '/kadirberber/magaza', '/kadirberber/randevularim', '/kadirberber/kvkk', '/yasal/cerez'] as $url) {
        foreach ($this->get($url)->headers->getCookies() as $cookie) {
            expect($allowed)->toContain($cookie->getName());
        }
    }
});

it('reserves the legal path', function () {
    expect(SlugGenerator::isReserved('yasal'))->toBeTrue();
});

// Final review I-5, M-5, I-4: the texts state only what the product does.
it('describes what the product really does', function () {
    $terms = LegalDocuments::render('kullanim-sartlari');
    expect($terms)->toContain('kendiliğinden yenilenir')->not->toContain('Abonelik dönemi sonunda yenilenmez')
        ->toContain('destek talebi');

    expect(LegalDocuments::render('veri-isleme'))->not->toContain('yedekleme');
    $notice = LegalDocuments::render('musteri-aydinlatma', ['seller' => ['name' => 'X', 'address' => '-', 'phone' => '-', 'email' => '-'], 'slug' => 'x']);
    expect($notice)->toContain('E-posta sağlayıcısı')->toContain('onay verdiğin andaki IP adresi')->toContain('Google Takvim');
    expect(__('kvkk.erase_confirm'))->toContain('IP');
});
