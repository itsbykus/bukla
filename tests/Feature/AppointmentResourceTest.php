<?php

use App\Booking\AvailabilityService;
use App\Enums\AppointmentStatus;
use App\Filament\Esnaf\Resources\Appointments\Pages\CreateAppointment;
use App\Filament\Esnaf\Resources\Appointments\Pages\ListAppointments;
use App\Filament\Esnaf\Resources\Customers\Pages\ListCustomers;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\StaffMember;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkingHour;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;

use function Pest\Livewire\livewire;

// Monday 2027-01-04 09:00 Istanbul.
beforeEach(function () {
    Carbon::setTestNow('2027-01-04 06:00:00');
    [$this->tenant, $this->staff, $this->offer, $this->customer] = bookingFixture();
    $owner = User::factory()->create();
    $owner->tenants()->attach($this->tenant, ['role' => 'owner']);
    $this->actingAs($owner);
    Filament::setCurrentPanel('esnaf');
    Filament::setTenant($this->tenant);
    app(CurrentTenant::class)->set($this->tenant);
});
afterEach(fn () => Carbon::setTestNow());

function apptAt(string $local, AppointmentStatus $status = AppointmentStatus::Confirmed): Appointment
{
    $start = CarbonImmutable::parse($local, 'Europe/Istanbul')->utc();

    return Appointment::factory()->create([
        'staff_member_id' => test()->staff->id, 'offer_id' => test()->offer->id, 'customer_id' => test()->customer->id,
        'starts_at' => $start, 'ends_at' => $start->addMinutes(30), 'blocked_until' => $start->addMinutes(30), 'status' => $status,
    ]);
}

it('lists appointments in the tenant timezone', function () {
    apptAt('2027-01-04 11:00');

    livewire(ListAppointments::class)->assertSee('04.01.2027 11.00');
});

it('cancels an appointment and frees the time again', function () {
    $a = apptAt('2027-01-04 11:00');

    livewire(ListAppointments::class)->callTableAction('cancel', $a);

    expect($a->fresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and(app(AvailabilityService::class)->isOffered($this->offer, $a->starts_at, $this->staff))->toBeTrue();
});

it('offers "no-show" and "completed" only once the appointment has started', function () {
    $future = apptAt('2027-01-04 11:00');
    $started = apptAt('2027-01-04 08:30');

    livewire(ListAppointments::class)
        ->assertTableActionHidden('no_show', $future)
        ->assertTableActionVisible('no_show', $started)
        ->callTableAction('no_show', $started);

    expect($started->fresh()->status)->toBe(AppointmentStatus::NoShow);
});

it('hides past appointments by default and shows them with the filter off', function () {
    $old = apptAt('2027-01-02 10:00');
    $today = apptAt('2027-01-04 11:00');

    livewire(ListAppointments::class)
        ->assertCanSeeTableRecords([$today])->assertCanNotSeeTableRecords([$old])
        ->filterTable('upcoming', false)
        ->assertCanSeeTableRecords([$old, $today]);
});

it('lets the esnaf book a phone appointment inside the minimum notice', function () {
    livewire(CreateAppointment::class)
        ->fillForm([
            'offer_id' => $this->offer->id, 'staff_member_id' => $this->staff->id, 'date' => '2027-01-04', 'time' => '09:30',
            'location' => 'in_person', 'customer_name' => 'Telefon Müşterisi', 'customer_phone' => '0532 111 22 33',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $a = Appointment::sole();
    expect($a->starts_at->equalTo(CarbonImmutable::parse('2027-01-04 09:30', 'Europe/Istanbul')))->toBeTrue()
        ->and($a->customer->phone)->toBe('+905321112233');
});

it('lets staff book only for themselves', function () {
    $colleague = StaffMember::factory()->create(['name' => 'Mehmet']);
    foreach (range(1, 6) as $weekday) {
        WorkingHour::create(['staff_member_id' => $colleague->id, 'weekday' => $weekday, 'starts_at' => '09:00', 'ends_at' => '18:00']);
    }
    $this->offer->staffMembers()->attach($colleague);
    $user = User::factory()->create();
    $user->tenants()->attach($this->tenant, ['role' => 'staff']);
    $this->staff->update(['user_id' => $user->id]);
    $this->actingAs($user);
    $form = [
        'offer_id' => $this->offer->id, 'date' => '2027-01-04', 'time' => '09:30',
        'location' => 'in_person', 'customer_name' => 'Telefon Müşterisi', 'customer_phone' => '0532 111 22 33',
    ];

    livewire(CreateAppointment::class)->fillForm($form + ['staff_member_id' => $colleague->id])->call('create')->assertHasFormErrors(['staff_member_id']);
    livewire(CreateAppointment::class)->fillForm($form + ['staff_member_id' => null])->call('create')->assertHasFormErrors(['staff_member_id']);
    expect(Appointment::count())->toBe(0);

    livewire(CreateAppointment::class)->fillForm($form + ['staff_member_id' => $this->staff->id])->call('create')->assertHasNoFormErrors();
    expect(Appointment::sole()->staff_member_id)->toBe($this->staff->id);
});

it('never lets the esnaf book a past day even with a long notice setting', function () {
    $this->tenant->update(['booking_min_notice_minutes' => 10080]);

    expect(app(AvailabilityService::class)->slots($this->offer->fresh(), CarbonImmutable::parse('2027-01-02', 'Europe/Istanbul'), minNoticeMinutes: 0))
        ->toBe([]);
});

it('reports a taken time as a form error, not a crash', function () {
    apptAt('2027-01-04 10:00');

    livewire(CreateAppointment::class)
        ->fillForm([
            'offer_id' => $this->offer->id, 'staff_member_id' => $this->staff->id, 'date' => '2027-01-04', 'time' => '10:00',
            'location' => 'in_person', 'customer_name' => 'X', 'customer_phone' => '0532 111 22 33',
        ])
        ->call('create')
        ->assertHasFormErrors(['time']);
});

it('never shows another tenant\'s appointments or customers', function () {
    $mine = apptAt('2027-01-04 11:00');
    [$other, $staff, $offer, $customer] = bookingFixture(); // a second tenant with its own customer
    $theirs = app(CurrentTenant::class)->run($other, fn () => Appointment::factory()->create([
        'staff_member_id' => $staff->id, 'offer_id' => $offer->id, 'customer_id' => $customer->id,
        'starts_at' => '2027-01-04 08:00:00', 'ends_at' => '2027-01-04 08:30:00', 'blocked_until' => '2027-01-04 08:30:00',
    ]));

    livewire(ListAppointments::class)
        ->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$theirs])->assertCountTableRecords(1);
    livewire(ListCustomers::class)->assertCountTableRecords(1);
});

it('searches customers by phone', function () {
    $zeynep = Customer::factory()->create(['name' => 'Zeynep', 'phone' => '+905329998877']);

    livewire(ListCustomers::class)->searchTable('9998877')
        ->assertCanSeeTableRecords([$zeynep])->assertCanNotSeeTableRecords([$this->customer]);
});
