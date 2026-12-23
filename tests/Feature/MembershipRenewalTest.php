<?php

use App\Customers\Otp\OtpSender;
use App\Livewire\MyBookings;
use App\Memberships\SendRenewalReminders;
use App\Messaging\SendCustomerMessage;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\CustomerMessage;
use App\Models\CustomerPackage;
use App\Models\Offer;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(fn () => Mail::fake());
afterEach(fn () => Carbon::setTestNow());

/** paidFixture + a membership month for the customer (+905321234567) ending 2027-02-10 06:00 UTC. */
function renewalFixture(): array
{
    [$tenant, $staff, $service, $customer] = paidFixture();
    [$membership, $period] = app(CurrentTenant::class)->run($tenant, function () use ($service, $customer) {
        $customer->update(['phone' => '+905321234567', 'name' => 'Zeynep Kaya']);
        $membership = Offer::factory()->create([
            'type' => 'membership', 'name' => 'Aylık sınırsız kesim', 'price_minor' => 150000, 'payment_mode' => 'full',
            'session_count' => null, 'duration_minutes' => null, 'location_mode' => null,
        ]);
        $membership->packageServices()->attach($service);
        $period = CustomerPackage::create([
            'customer_id' => $customer->id, 'offer_id' => $membership->id, 'order_id' => null, 'sessions_total' => null,
            'starts_at' => '2027-01-10 06:00:00', 'expires_at' => '2027-02-10 06:00:00',
        ]);

        return [$membership, $period];
    });

    return [$tenant, $staff, $service, $customer, $membership, $period];
}

/** @return list<SendCustomerMessage> */
function renewalJobs(): array
{
    $jobs = [];
    Bus::assertDispatched(SendCustomerMessage::class, function (SendCustomerMessage $job) use (&$jobs) {
        $jobs[] = $job;

        return true;
    });

    return array_values(array_filter($jobs, fn (SendCustomerMessage $j) => $j->kind === 'membership_renewal'));
}

function sentRenewals(Tenant $tenant): int
{
    return app(CurrentTenant::class)->run($tenant, fn () => CustomerMessage::query()->where('kind', 'membership_renewal')->count());
}

it('sends one renewal link three days before the period ends', function () {
    [$tenant, , , $customer, $membership] = renewalFixture();

    expect(app(SendRenewalReminders::class)->handle(CarbonImmutable::parse('2027-02-06 06:00:00')))->toBe(0)
        ->and(sentRenewals($tenant))->toBe(0);

    Bus::fake([SendCustomerMessage::class]);
    expect(app(SendRenewalReminders::class)->handle(CarbonImmutable::parse('2027-02-07 06:00:00')))->toBe(1);
    [$job] = renewalJobs();
    expect($job->customerId)->toBe($customer->id)
        ->and($job->params[0])->toBe('Zeynep Kaya')
        ->and($job->params[1])->toBe('Aylık sınırsız kesim')
        ->and($job->params[2])->toBe('10 Şubat')
        ->and($job->params[3])->toContain(tenantUrl($tenant->slug, "/ode/{$membership->id}"))->toContain('signature=');
});

it('sends the renewal only once', function () {
    [$tenant] = renewalFixture();

    app(SendRenewalReminders::class)->handle(CarbonImmutable::parse('2027-02-07 06:00:00'));
    expect(app(SendRenewalReminders::class)->handle(CarbonImmutable::parse('2027-02-08 06:00:00')))->toBe(0)
        ->and(sentRenewals($tenant))->toBe(1);
});

it('skips memberships already renewed, stopped or no longer sold', function () {
    $at = CarbonImmutable::parse('2027-02-07 06:00:00');

    // Renewed: the next month is already paid.
    [$tenant, , , $customer, $membership, $period] = renewalFixture();
    app(CurrentTenant::class)->run($tenant, fn () => CustomerPackage::create([
        'customer_id' => $customer->id, 'offer_id' => $membership->id, 'sessions_total' => null,
        'starts_at' => '2027-02-10 06:00:00', 'expires_at' => '2027-03-10 06:00:00',
    ]));
    expect(app(SendRenewalReminders::class)->handle($at))->toBe(0);

    // Stopped by the customer.
    [$tenant, , , , , $period] = renewalFixture();
    app(CurrentTenant::class)->run($tenant, fn () => $period->update(['renewal_stopped_at' => now()]));
    expect(app(SendRenewalReminders::class)->handle($at))->toBe(0);

    // The plan no longer sells memberships.
    [$tenant] = renewalFixture();
    $tenant->changePlan('baslangic');
    expect(app(SendRenewalReminders::class)->handle($at))->toBe(0);
});

it('lets the customer stop renewal reminders', function () {
    [$tenant, , , , , $period] = renewalFixture();
    Carbon::setTestNow('2027-01-20 06:00:00'); // inside the month (paidFixture sets 4 January)
    app(CurrentTenant::class)->clear();

    Livewire::test(MyBookings::class, ['tenantId' => $tenant->id])
        ->set('phone', '0532 123 45 67')->call('requestCode')
        ->set('code', app(OtpSender::class)->lastCodeFor('+905321234567'))->call('verify')
        ->assertSee(__('my_bookings.stop_renewal'))
        ->call('stopRenewal', $period->id)
        ->assertDontSee(__('my_bookings.stop_renewal'))->assertSee(__('my_bookings.renewal_stopped'));

    expect(app(CurrentTenant::class)->run($tenant, fn () => $period->fresh()->renewal_stopped_at))->not->toBeNull();
});

it('does not let one customer stop another customer\'s reminders', function () {
    [$tenant, , , , , $period] = renewalFixture();
    Carbon::setTestNow('2027-01-20 06:00:00'); // inside the month (paidFixture sets 4 January)
    app(CurrentTenant::class)->clear();

    Livewire::test(MyBookings::class, ['tenantId' => $tenant->id])
        ->set('phone', '0533 999 88 77')->call('requestCode')
        ->set('code', app(OtpSender::class)->lastCodeFor('+905339998877'))->call('verify')
        ->call('stopRenewal', $period->id)->assertStatus(404);
});

it('tells the customer the package balance after a completed session', function () {
    [$tenant, $staff, $service, $customer] = paidFixture();
    [$package, $appointment] = app(CurrentTenant::class)->run($tenant, function () use ($staff, $service, $customer) {
        $offer = Offer::factory()->package()->create(['name' => '4 Seans Paketi', 'session_count' => 4]);
        $package = CustomerPackage::create([
            'customer_id' => $customer->id, 'offer_id' => $offer->id, 'sessions_total' => 4, 'sessions_used' => 1,
            'expires_at' => '2027-04-04 06:00:00',
        ]);
        $appointment = Appointment::factory()->create([
            'staff_member_id' => $staff->id, 'offer_id' => $service->id, 'customer_id' => $customer->id, 'customer_package_id' => $package->id,
            'starts_at' => '2027-01-05 08:00:00', 'ends_at' => '2027-01-05 08:30:00', 'blocked_until' => '2027-01-05 08:30:00', 'status' => 'confirmed',
        ]);

        return [$package, $appointment];
    });
    Bus::fake([SendCustomerMessage::class]);

    app(CurrentTenant::class)->run($tenant, function () use ($appointment) {
        $appointment->update(['status' => 'completed']);
        $appointment->update(['notes' => 'tekrar kaydedildi']);
    });

    Bus::assertDispatchedTimes(SendCustomerMessage::class, 1);
    Bus::assertDispatched(SendCustomerMessage::class, fn (SendCustomerMessage $job) => $job->kind === 'package_balance'
        && $job->params === [$customer->name, '4 Seans Paketi', '3', '4 Nisan 2027']);
});

it('does not send a balance for an unlimited membership', function () {
    [$tenant, $staff, $service, $customer, , $period] = renewalFixture();
    $appointment = app(CurrentTenant::class)->run($tenant, fn () => Appointment::factory()->create([
        'staff_member_id' => $staff->id, 'offer_id' => $service->id, 'customer_id' => $customer->id, 'customer_package_id' => $period->id,
        'starts_at' => '2027-01-15 08:00:00', 'ends_at' => '2027-01-15 08:30:00', 'blocked_until' => '2027-01-15 08:30:00', 'status' => 'confirmed',
    ]));
    Bus::fake([SendCustomerMessage::class]);

    app(CurrentTenant::class)->run($tenant, fn () => $appointment->update(['status' => 'completed']));

    Bus::assertNotDispatched(SendCustomerMessage::class);
});

it('rejects a malformed reschedule date with a message, not an error page', function () {
    Carbon::setTestNow('2027-01-04 06:00:00');
    [$tenant, $staff, $service, $customer] = paidFixture();
    $appointment = app(CurrentTenant::class)->run($tenant, function () use ($staff, $service, $customer) {
        $customer->update(['phone' => '+905321234567']);

        return Appointment::factory()->create([
            'staff_member_id' => $staff->id, 'offer_id' => $service->id, 'customer_id' => $customer->id,
            'starts_at' => '2027-01-08 08:00:00', 'ends_at' => '2027-01-08 08:30:00', 'blocked_until' => '2027-01-08 08:30:00', 'status' => 'confirmed',
        ]);
    });
    app(CurrentTenant::class)->clear();

    Livewire::test(MyBookings::class, ['tenantId' => $tenant->id])
        ->set('phone', '0532 123 45 67')->call('requestCode')
        ->set('code', app(OtpSender::class)->lastCodeFor('+905321234567'))->call('verify')
        ->call('startReschedule', $appointment->id)
        ->set('rescheduleDate', 'bozuk')->assertOk()
        ->call('reschedule', $appointment->id, '2027-13-45', '10:00')->assertOk()
        ->assertSet('error', __('my_bookings.errors.taken'));
});
