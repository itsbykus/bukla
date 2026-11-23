<?php

use App\Customers\Otp\OtpSender;
use App\Customers\PhoneVerification;
use App\Enums\AppointmentStatus;
use App\Livewire\BookingSheet;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Order;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

// Monday 2027-01-04 09:00 Istanbul; first free time 10.00.
beforeEach(fn () => Carbon::setTestNow('2027-01-04 06:00:00'));
afterEach(fn () => Carbon::setTestNow());

function detailsFilled($tenant, $offer, string $phone = '0532 123 45 67'): Testable
{
    app(CurrentTenant::class)->clear();

    return Livewire::test(BookingSheet::class, ['tenantId' => $tenant->id])
        ->call('openFor', $offer->id)->set('time', '10:00')->call('next')
        ->set('name', 'Zeynep Kaya')->set('phone', $phone);
}

function lastCode(string $phone = '+905321234567'): ?string
{
    return app(OtpSender::class)->lastCodeFor($phone);
}

it('asks for the code before booking an unpaid service', function () {
    [$tenant, , $offer] = bookingFixture();

    $sheet = detailsFilled($tenant, $offer)->call('book')->assertSet('step', 'verify')->assertSee('67');
    expect(app(CurrentTenant::class)->run($tenant, fn () => Appointment::count()))->toBe(0)
        ->and(lastCode())->not->toBeNull();

    $sheet->set('code', lastCode())->call('verify')->assertSet('step', 'done');
    expect(app(CurrentTenant::class)->run($tenant, fn () => Appointment::sole()->status))->toBe(AppointmentStatus::Confirmed);
});

it('does not book with a wrong code', function () {
    [$tenant, , $offer] = bookingFixture();

    detailsFilled($tenant, $offer)->call('book')
        ->set('code', lastCode() === '000000' ? '111111' : '000000')->call('verify')
        ->assertSet('step', 'verify')->assertSee(__('otp.wrong'));

    expect(app(CurrentTenant::class)->run($tenant, fn () => Appointment::count()))->toBe(0);
});

it('skips the code on a remembered device', function () {
    [$tenant, , $offer] = bookingFixture();
    $cookie = json_encode(['+905321234567' => now()->addDays(10)->getTimestamp()]);
    app(CurrentTenant::class)->clear();

    Livewire::withCookie(PhoneVerification::COOKIE, $cookie)
        ->test(BookingSheet::class, ['tenantId' => $tenant->id])
        ->call('openFor', $offer->id)->set('time', '10:00')->call('next')
        ->set('name', 'Zeynep Kaya')->set('phone', '0532 123 45 67')->call('book')
        ->assertSet('step', 'done');

    expect(app(OtpSender::class)->sent)->toBe([]);
});

it('cannot skip verification by calling the final action directly', function () {
    [$tenant, , $offer] = paidFixture();

    detailsFilled($tenant, $offer)->call('book')->set('consent', true)->call('pay');
    // Not at the consent step, and even if it were, the phone is unverified.
    detailsFilled($tenant, $offer)->set('consent', true)->call('verify')->call('pay');

    app(CurrentTenant::class)->run($tenant, function () {
        expect(Appointment::count())->toBe(0)->and(Order::count())->toBe(0);
    });
});

it('verifies before the consent step for paid services', function () {
    [$tenant, , $offer] = paidFixture();

    detailsFilled($tenant, $offer)->call('book')->assertSet('step', 'verify')
        ->set('code', lastCode())->call('verify')->assertSet('step', 'consent')
        ->set('consent', true)->call('pay')->assertSet('step', 'pay');
});

it('updates the email of a verified returning customer but keeps the name', function () {
    [$tenant, , $offer] = bookingFixture();
    app(CurrentTenant::class)->run($tenant, fn () => Customer::factory()->create([
        'phone' => '+905321234567', 'name' => 'Zeynep K.', 'email' => 'eski@example.com',
    ]));

    detailsFilled($tenant, $offer)->set('name', 'Başka Ad')->set('email', 'yeni@example.com')->call('book')->passOtp()
        ->assertSet('step', 'done');

    $customer = app(CurrentTenant::class)->run($tenant, fn () => Customer::query()->where('phone', '+905321234567')->sole());
    expect($customer->email)->toBe('yeni@example.com')->and($customer->name)->toBe('Zeynep K.');
});

it('shows the throttle message instead of sending a fourth code', function () {
    [$tenant, , $offer] = bookingFixture();
    $sheet = detailsFilled($tenant, $offer)->call('book');
    foreach (range(1, 2) as $i) {
        $this->travel(61)->seconds();
        $sheet->call('sendCode');
    }
    $this->travel(61)->seconds();

    $sheet->call('sendCode')->assertSee(__('otp.throttled', ['seconds' => 417]));
    expect(app(OtpSender::class)->sent)->toHaveCount(3);
});
