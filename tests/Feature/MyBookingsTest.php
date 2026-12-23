<?php

use App\Customers\Otp\OtpSender;
use App\Customers\PhoneVerification;
use App\Customers\Privacy\ExportCustomerData;
use App\Enums\AppointmentStatus;
use App\Enums\OrderStatus;
use App\Livewire\BookingSheet;
use App\Livewire\MyBookings;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\DataRequest;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\NewDataRequest;
use App\Support\PhoneNumber;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

// packageFixture: now = Monday 2027-01-04 06:00 UTC (09.00 Istanbul); cancel_notice_hours = 24.
beforeEach(fn () => Storage::fake(config('bukla.digital_disk')));
afterEach(fn () => Carbon::setTestNow());

function myPage(Tenant $tenant, ?string $prefill = null): Testable
{
    app(CurrentTenant::class)->clear();

    return Livewire::test(MyBookings::class, ['tenantId' => $tenant->id, 'prefillPhone' => $prefill]);
}

function signIn(Testable $page, string $phone = '0532 123 45 67'): Testable
{
    $page->set('phone', $phone)->call('requestCode')->assertSet('step', 'verify');

    return $page->set('code', app(OtpSender::class)->lastCodeFor((string) PhoneNumber::normalize($phone)))
        ->call('verify')->assertSet('step', 'list');
}

/** A confirmed paid appointment (Wednesday 11.00 Istanbul), a package and a bought file for +905321234567. */
function myRecords(): array
{
    $fx = packageFixture();
    $order = paidOrder($fx, utc: '2027-01-06 08:00:00');
    $balance = ownedPackage($fx);
    $file = app(CurrentTenant::class)->run($fx[0], function () use ($order) {
        $offer = Offer::factory()->digital()->create(['name' => 'Tarif Kitabı']);

        return Order::factory()->create([
            'offer_id' => $offer->id, 'customer_id' => $order->customer_id, 'status' => OrderStatus::Paid, 'paid_at' => now(),
        ]);
    });

    return [$fx, $order, $balance, $file];
}

it('opens with a code and lists upcoming appointments, packages and files', function () {
    [$fx, $order] = myRecords();

    signIn(myPage($fx[0]))
        ->assertSee($fx[2]->name)->assertSee('6 Ocak')->assertSee('11.00')
        ->assertSee(__('my_bookings.free_until', ['when' => '5 Ocak 11.00']))
        ->assertSee('5 Seans Paketi')->assertSee(__('my_bookings.sessions_left', ['left' => 5, 'total' => 5]))
        ->assertSee('Tarif Kitabı')->assertSee('/indir/', false);
});

it('prefills the phone from a signed link and asks only for the code', function () {
    [$fx, $order] = myRecords();
    $url = app(CurrentTenant::class)->run($fx[0], fn () => $order->customer->myBookingsUrl($fx[0]));
    app(CurrentTenant::class)->clear();

    // Security review: a forwarded link must not reveal the number, not even in the page state.
    $this->get($url)->assertOk()->assertSee('+90 5•• ••• •• 67')
        ->assertDontSee('5321234567')->assertDontSee('532 123 45 67');

    myPage($fx[0], '+905321234567')->assertSet('step', 'phone')->assertSet('phone', '')
        ->call('requestCode')->assertSet('step', 'verify')->assertSet('phone', '')
        ->set('code', app(OtpSender::class)->lastCodeFor('+905321234567'))->call('verify')
        ->assertSet('step', 'list')->assertSee('5 Seans Paketi');
});

it('opens straight away on a remembered device', function () {
    [$fx] = myRecords();
    app(CurrentTenant::class)->clear();

    Livewire::withCookie(PhoneVerification::COOKIE, json_encode(['+905321234567' => now()->addDays(10)->getTimestamp()]))
        ->test(MyBookings::class, ['tenantId' => $fx[0]->id])
        ->assertSet('step', 'list')->assertSee('5 Seans Paketi');

    expect(app(OtpSender::class)->sent)->toBe([]);
});

it('ignores a link with a broken signature', function () {
    [$fx, $order] = myRecords();
    $url = app(CurrentTenant::class)->run($fx[0], fn () => $order->customer->myBookingsUrl($fx[0]));
    app(CurrentTenant::class)->clear();
    $other = app(CurrentTenant::class)->run($fx[0], fn () => Customer::factory()->create(['phone' => '+905329998877']));

    $this->get(preg_replace('/c=\d+/', "c={$other->id}", $url))->assertOk()
        ->assertDontSee('•• 77')->assertDontSee('•• 67')->assertDontSee($fx[2]->name);
});

it('answers the same for unknown phones', function () {
    [$fx] = myRecords();

    $known = myPage($fx[0])->set('phone', '0532 123 45 67')->call('requestCode');
    $unknown = myPage($fx[0])->set('phone', '0532 000 00 00')->call('requestCode');

    $known->assertSet('step', 'verify')->assertSee(__('otp.sent', ['phone' => '+90 5•• ••• •• 67']));
    $unknown->assertSet('step', 'verify')->assertSee(__('otp.sent', ['phone' => '+90 5•• ••• •• 00']));
    expect(app(OtpSender::class)->sent)->toHaveCount(2);

    signIn(myPage($fx[0]), '0532 000 00 01')->assertSee(__('my_bookings.empty'));
});

it('shows only the verified customer\'s own records', function () {
    [$fx] = myRecords();
    paidOrder($fx, '+905329998877', '2027-01-07 08:00:00'); // someone else, same tenant
    $otherTenant = packageFixture(['slug' => 'baska-esnaf']);
    app(CurrentTenant::class)->run($otherTenant[0], fn () => $otherTenant[2]->update(['name' => 'Başka yerdeki hizmet']));
    paidOrder($otherTenant, '+905321234567', '2027-01-08 08:00:00'); // same phone, other tenant

    signIn(myPage($fx[0]))
        ->assertSee('6 Ocak')->assertDontSee('7 Ocak')->assertDontSee('8 Ocak')->assertDontSee('Başka yerdeki hizmet');
});

it('refuses to cancel someone else\'s appointment', function () {
    [$fx] = myRecords();
    $foreign = paidOrder($fx, '+905329998877', '2027-01-07 08:00:00');

    signIn(myPage($fx[0]))->call('cancel', $foreign->appointment_id)->assertStatus(404);

    expect(app(CurrentTenant::class)->run($fx[0], fn () => $foreign->appointment->fresh()->status))->toBe(AppointmentStatus::Confirmed);
});

it('cancels in time with a refund and late without one', function () {
    [$fx, $order] = myRecords();
    $late = paidOrder($fx, utc: '2027-01-04 09:00:00'); // 3 hours ahead

    $page = signIn(myPage($fx[0]))->assertSee(__('my_bookings.preview.late_paid'))
        ->call('cancel', $order->appointment_id)->assertSee(__('my_bookings.cancelled_refunded', ['amount' => '₺450']))
        ->call('cancel', $late->appointment_id)->assertSee(__('my_bookings.cancelled_late'));

    app(CurrentTenant::class)->run($fx[0], function () use ($order, $late) {
        expect($order->fresh()->status)->toBe(OrderStatus::Refunded)
            ->and($late->fresh()->status)->toBe(OrderStatus::Paid)
            ->and(Appointment::query()->where('status', AppointmentStatus::Cancelled)->count())->toBe(2);
    });
});

it('reschedules within the limit', function () {
    [$fx, $order] = myRecords();

    signIn(myPage($fx[0]))
        ->call('reschedule', $order->appointment_id, '2027-01-07', '12:00')
        ->assertSee(__('my_bookings.moved'))
        ->call('reschedule', $order->appointment_id, '2027-01-08', '12:00')
        ->assertSee(__('my_bookings.errors.reschedule_limit'));

    $moved = app(CurrentTenant::class)->run($fx[0], fn () => $order->appointment->fresh());
    expect($moved->starts_at->setTimezone('Europe/Istanbul')->format('Y-m-d H:i'))->toBe('2027-01-07 12:00')
        ->and($moved->reschedule_count)->toBe(1);
});

it('offers times that overlap the appointment being moved, but not its own time', function () {
    [$fx, $order] = myRecords(); // Wednesday 11.00 Istanbul
    app(CurrentTenant::class)->run($fx[0], function () use ($fx, $order) {
        $fx[2]->update(['duration_minutes' => 60]);
        $order->appointment->update(['ends_at' => $order->appointment->starts_at->addHour(), 'blocked_until' => $order->appointment->starts_at->addHour()]);
    });

    $page = signIn(myPage($fx[0]))->call('startReschedule', $order->appointment_id)->set('rescheduleDate', '2027-01-06');

    expect(collect($page->viewData('times'))->pluck('time'))->toContain('11:30')->not->toContain('11:00');
});

it('links to my bookings from the done screen', function () {
    [$tenant, , $offer] = bookingFixture();
    Carbon::setTestNow('2027-01-04 06:00:00');
    app(CurrentTenant::class)->clear();

    Livewire::test(BookingSheet::class, ['tenantId' => $tenant->id])
        ->call('openFor', $offer->id)->set('time', '10:00')->call('next')
        ->set('name', 'Zeynep Kaya')->set('phone', '0532 123 45 67')->call('book')->passOtp()
        ->assertSet('step', 'done')->assertSee(tenantUrl($tenant->slug, '/randevularim?c='), false);

    $this->get(tenantUrl($tenant->slug))->assertSee('href="/randevularim"', false);
});

/** bookingFixture + the owner + a customer for +905321234567 (Monday 2027-01-04 09.00 Istanbul). */
function privacyPage(): array
{
    Carbon::setTestNow('2027-01-04 06:00:00');
    [$tenant] = bookingFixture();
    $owner = User::factory()->create();
    $owner->tenants()->attach($tenant, ['role' => 'owner']);
    $customer = app(CurrentTenant::class)->run($tenant, fn () => Customer::factory()->create(['phone' => '+905321234567', 'name' => 'Zeynep Kaya']));

    return [$tenant, $owner, $customer];
}

it('downloads the verified customer\'s data', function () {
    [$tenant, , $customer] = privacyPage();
    myPage($tenant)->call('downloadData')->assertForbidden();

    $page = signIn(myPage($tenant));
    $expected = json_encode(app(CurrentTenant::class)->run($tenant, fn () => app(ExportCustomerData::class)->handle($customer->fresh())),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $page->assertSee(__('kvkk.download'))->call('downloadData')->assertFileDownloaded("verilerim-{$tenant->slug}.json", $expected);
});

it('asks for erasure once', function () {
    [$tenant, $owner] = privacyPage();
    Notification::fake();
    $page = signIn(myPage($tenant));

    $page->call('requestErasure')->assertSee(__('kvkk.erase_requested', ['days' => 30]))->assertDontSee(__('kvkk.erase'));
    $page->call('requestErasure')->assertSee(__('kvkk.erase_requested', ['days' => 30]));

    expect(app(CurrentTenant::class)->run($tenant, fn () => DataRequest::query()->where('status', 'open')->count()))->toBe(1);
    Notification::assertSentToTimes($owner, NewDataRequest::class, 1);
});

it('limits privacy actions per phone', function () {
    [$tenant] = privacyPage();
    $page = signIn(myPage($tenant));

    foreach (range(1, 5) as $i) {
        $page->call('downloadData')->assertSet('error', null);
    }
    $page->call('downloadData')->assertSet('error', __('kvkk.throttled'))->assertNoFileDownloaded();
});
