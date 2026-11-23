<?php

use App\Enums\AppointmentStatus;
use App\Filament\Esnaf\Pages\Calendar;
use App\Filament\Esnaf\Pages\Today;
use App\Filament\Esnaf\Resources\Appointments\Pages\ListAppointments;
use App\Models\Appointment;
use App\Models\StaffMember;
use App\Models\TimeOff;
use App\Models\User;
use App\Models\WorkingHour;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

use function Pest\Livewire\livewire;

// Monday 2027-01-04 06:00 UTC (09.00 Istanbul); the fixture's staff "Kadir" works Mon–Sat 09–18.
beforeEach(function () {
    Carbon::setTestNow('2027-01-04 06:00:00');
    $this->fx = bookingFixture();
    [$this->tenant, $this->kadir, $this->offer, $this->customer] = $this->fx;
    $this->ayse = app(CurrentTenant::class)->run($this->tenant, function () {
        $ayse = StaffMember::factory()->create(['name' => 'Ayşe']);
        WorkingHour::create(['staff_member_id' => $ayse->id, 'weekday' => 1, 'starts_at' => '08:00', 'ends_at' => '20:00']);

        return $ayse;
    });
});
afterEach(fn () => Carbon::setTestNow());

function calAppt($test, StaffMember $staff, string $utc, int $minutes = 30): Appointment
{
    return app(CurrentTenant::class)->run($test->tenant, fn () => Appointment::factory()->create([
        'staff_member_id' => $staff->id, 'offer_id' => $test->offer->id, 'customer_id' => $test->customer->id,
        'status' => AppointmentStatus::Confirmed, 'starts_at' => $utc,
        'ends_at' => CarbonImmutable::parse($utc)->addMinutes($minutes), 'blocked_until' => CarbonImmutable::parse($utc)->addMinutes($minutes),
    ]));
}

function asStaffUser($test, StaffMember $staff): User
{
    $user = User::factory()->create();
    $user->tenants()->attach($test->tenant, ['role' => 'staff']);
    app(CurrentTenant::class)->run($test->tenant, fn () => $staff->update(['user_id' => $user->id]));
    actAsEsnafFor($test->tenant);
    test()->actingAs($user);

    return $user;
}

it('places appointments in their staff column and time rows', function () {
    calAppt($this, $this->kadir, '2027-01-04 07:00:00'); // 10.00–10.30 Istanbul
    actAsEsnafFor($this->tenant);

    livewire(Calendar::class)
        ->assertSee('Kadir')->assertSee('Ayşe')
        ->assertSeeHtml('data-start="10:00"')->assertSeeHtml('data-rows="2"')
        ->assertSeeHtml('data-from="08:00"')->assertSeeHtml('data-to="20:00"'); // the earliest and latest staff hours
});

it('moves between days and shows time off', function () {
    calAppt($this, $this->kadir, '2027-01-05 07:00:00'); // Tuesday
    app(CurrentTenant::class)->run($this->tenant, fn () => TimeOff::create([
        'staff_member_id' => $this->kadir->id, 'starts_at' => '2027-01-05 10:00:00', 'ends_at' => '2027-01-05 11:00:00', 'reason' => 'Doktor',
    ]));
    actAsEsnafFor($this->tenant);

    livewire(Calendar::class)->assertSet('date', '2027-01-04')->assertDontSeeHtml('data-start="10:00"')
        ->call('nextDay')->assertSet('date', '2027-01-05')
        ->assertSeeHtml('data-start="10:00"')->assertSee('Doktor')
        ->call('today')->assertSet('date', '2027-01-04')
        ->set('date', '2027-01-05')->assertSee('Doktor');
});

it('shows staff only their own appointments', function () {
    $mine = calAppt($this, $this->ayse, '2027-01-04 08:00:00'); // 11.00
    $theirs = calAppt($this, $this->kadir, '2027-01-04 07:00:00'); // 10.00
    asStaffUser($this, $this->ayse);

    livewire(Calendar::class)->assertSee('Ayşe')->assertDontSee('Kadir')
        ->assertSeeHtml('data-start="11:00"')->assertDontSeeHtml('data-start="10:00"');
    livewire(ListAppointments::class)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$theirs]);
    livewire(Today::class)->assertSee('11.00')->assertDontSee('10.00');
});

it('shows a staff user without a staff record nothing', function () {
    calAppt($this, $this->kadir, '2027-01-04 07:00:00');
    $user = User::factory()->create();
    $user->tenants()->attach($this->tenant, ['role' => 'staff']);
    actAsEsnafFor($this->tenant);
    $this->actingAs($user);

    livewire(Calendar::class)->assertDontSeeHtml('data-start=');
});

it('shows the owner every staff column', function () {
    calAppt($this, $this->kadir, '2027-01-04 07:00:00');
    calAppt($this, $this->ayse, '2027-01-04 08:00:00');
    actAsEsnafFor($this->tenant);

    livewire(Calendar::class)->assertSeeHtml('data-start="10:00"')->assertSeeHtml('data-start="11:00"');
});
