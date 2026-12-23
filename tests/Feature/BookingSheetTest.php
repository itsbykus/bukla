<?php

use App\Enums\AppointmentStatus;
use App\Livewire\BookingSheet;
use App\Models\Appointment;
use App\Models\Offer;
use App\Models\StaffMember;
use App\Models\WorkingHour;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

// Monday 2027-01-04 09:00 Istanbul, minimum notice 60 → first time today is 10.00.
beforeEach(function () {
    Carbon::setTestNow('2027-01-04 06:00:00');
    [$this->tenant, $this->staff, $this->offer, $this->customer] = bookingFixture();
    app(CurrentTenant::class)->clear(); // the sheet sets its own context, like a fresh request
});
afterEach(fn () => Carbon::setTestNow());

function sheet(): Testable
{
    return Livewire::test(BookingSheet::class, ['tenantId' => test()->tenant->id])->call('openFor', test()->offer->id);
}

it('opens on the first day with free times and lists them as 14.30-style times', function () {
    sheet()->assertSet('open', true)->assertSet('date', '2027-01-04')
        ->assertSee('10.00')->assertDontSee('09.30');
});

it('shows 14:30-style times on an English page', function () {
    $this->tenant->update(['locale' => 'en']);
    app()->setLocale('en'); // what ResolvePublicTenant does for this tenant

    sheet()->assertSee('10:00')->assertDontSee('10.00');
});

it('books a free time and shows the summary', function () {
    sheet()->set('time', '10:00')->call('next')
        ->set('name', 'Zeynep Kaya')->set('phone', '0532 123 45 67')->call('book')->passOtp()
        ->assertHasNoErrors()->assertSet('step', 'done')->assertSee('10.00');

    app(CurrentTenant::class)->set($this->tenant);
    $a = Appointment::sole();
    expect($a->status)->toBe(AppointmentStatus::Confirmed)
        ->and($a->customer->phone)->toBe('+905321234567')
        ->and($a->starts_at->equalTo(CarbonImmutable::parse('2027-01-04 10:00', 'Europe/Istanbul')))->toBeTrue();
});

it('links the privacy notice on the visitor host', function () {
    Livewire::test(BookingSheet::class, ['tenantId' => $this->tenant->id, 'kvkkUrl' => '/kvkk'])->call('openFor', $this->offer->id)
        ->set('time', '10:00')->call('next')->assertSee('href="/kvkk"', false)->assertDontSee('/'.$this->tenant->slug.'/kvkk');

    $this->get('http://'.$this->tenant->slug.'.'.config('bukla.app_domain').'/')->assertOk(); // the page passes its own link in
});

it('validates the name and phone', function () {
    sheet()->set('time', '10:00')->call('next')->set('name', 'Z')->set('phone', '123')->call('book')->passOtp()
        ->assertHasErrors(['name', 'phone'])->assertSet('step', 'details');
});

it('explains a time taken meanwhile and goes back to the times', function () {
    $component = sheet()->set('time', '10:00')->call('next')->set('name', 'Zeynep')->set('phone', '05321234567');
    app(CurrentTenant::class)->run($this->tenant, fn () => Appointment::factory()->create([
        'staff_member_id' => $this->staff->id, 'offer_id' => $this->offer->id, 'customer_id' => $this->customer->id,
        'starts_at' => '2027-01-04 07:00:00', 'ends_at' => '2027-01-04 07:30:00', 'blocked_until' => '2027-01-04 07:30:00',
    ]));

    $component->call('book')->passOtp()->assertSet('step', 'pick')->assertSet('time', null)
        ->assertSee(__('booking.errors.taken'));
});

it('rejects booking an offer deactivated after the sheet opened', function () {
    $component = sheet()->set('time', '10:00')->call('next')->set('name', 'Zeynep')->set('phone', '05321234567');
    app(CurrentTenant::class)->run($this->tenant, fn () => $this->offer->update(['is_active' => false]));

    $component->call('book')->passOtp()->assertSee(__('booking.errors.unavailable'));
    app(CurrentTenant::class)->set($this->tenant);
    expect(Appointment::count())->toBe(0);
});

it('never opens another tenant\'s offer', function () {
    [, , $foreignOffer] = bookingFixture();
    app(CurrentTenant::class)->clear();

    Livewire::test(BookingSheet::class, ['tenantId' => $this->tenant->id])->call('openFor', $foreignOffer->id)
        ->assertSet('offerId', null)->assertSee(__('booking.errors.unavailable'))->assertDontSee($foreignOffer->name);
});

it('does not let the client change the tenant', function () {
    [$other] = bookingFixture();

    sheet()->set('tenantId', $other->id);
})->throws(CannotUpdateLockedPropertyException::class);

it('shows the staff choice only when several people provide the service', function () {
    sheet()->assertDontSee(__('booking.anyone'));

    app(CurrentTenant::class)->run($this->tenant, function () {
        $emre = StaffMember::factory()->create(['name' => 'Emre']);
        WorkingHour::create(['staff_member_id' => $emre->id, 'weekday' => 1, 'starts_at' => '09:00', 'ends_at' => '18:00']);
        $this->offer->staffMembers()->attach($emre);
    });

    sheet()->assertSee(__('booking.anyone'))->assertSee('Emre');
});

it('is placed on the public page and opened from the offer cards', function () {
    app(CurrentTenant::class)->run($this->tenant, fn () => Offer::query()->update(['name' => 'Saç Kesimi']));

    $this->get(tenantUrl($this->tenant->slug, '/magaza'))
        ->assertSeeLivewire(BookingSheet::class)
        ->assertSee("\$dispatch('open-booking', { offerId: {$this->offer->id} })", false);
});

it('drops a date, time or place the browser made up instead of failing', function () {
    sheet()->set('date', 'yarın')->assertSet('date', null)->assertSet('time', null)
        ->set('date', '2027-02-31')->assertSet('date', null)
        ->set('date', '2027-01-04')->set('time', '25:99')->assertSet('time', null)
        ->set('location', 'uzay')->assertSet('location', 'in_person')
        ->assertOk();
});

it('books nothing when book is called without a time', function () {
    sheet()->set('name', 'Zeynep Kaya')->set('phone', '0532 123 45 67')->call('book')->passOtp()
        ->assertSet('step', 'pick')->assertSee(__('booking.errors.pick_time'));

    app(CurrentTenant::class)->set($this->tenant);
    expect(Appointment::count())->toBe(0);
});
