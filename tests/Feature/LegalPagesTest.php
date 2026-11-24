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

    $this->get('/kadirberber/kvkk')->assertOk()
        ->assertSee('Kadir Berber')->assertSee('veri sorumlusu')
        ->assertSee(LegalDocuments::version('musteri-aydinlatma'));
});

it('hides the customer notice of a suspended tenant', function () {
    publicTenant()->changeStatus(TenantStatus::Suspended);

    $this->get('/kadirberber/kvkk')->assertNotFound();
});

it('marks drafts', function () {
    config(['legal.draft' => true]);
    expect(LegalDocuments::render('aydinlatma'))->toStartWith(__('legal.draft_banner'));

    config(['legal.draft' => false]);
    expect(LegalDocuments::render('aydinlatma'))->not->toStartWith(__('legal.draft_banner'));
});

it('falls back to TR/tr', function () {
    expect(LegalDocuments::render('aydinlatma', [], 'DE', 'de'))->toBe(LegalDocuments::render('aydinlatma'));
});

it('refuses an unknown document', function () {
    LegalDocuments::render('yok');
})->throws(InvalidArgumentException::class);

it('links the notices from public pages', function () {
    publicTenant();
    $cookies = route('legal.show', 'cerez');

    $this->get('/kadirberber')->assertOk()->assertSee('href="/kadirberber/kvkk"', false)->assertSee('href="'.$cookies.'"', false);
    $this->get('/kadirberber/randevularim')->assertOk()->assertSee('href="/kadirberber/kvkk"', false)->assertSee('href="'.$cookies.'"', false);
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
