<?php

use App\Enums\AppointmentStatus;
use App\Filament\Esnaf\Pages\Today;
use App\Models\Appointment;
use App\Models\Order;
use App\Models\User;
use App\Panel\Earnings;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

use function Pest\Livewire\livewire;

afterEach(fn () => Carbon::setTestNow());

/** An appointment of the fixture's customer at a UTC time, in a given status, with an optional price. */
function apptOf(array $fx, string $utc, AppointmentStatus $status, int $price = 20000): Appointment
{
    return app(CurrentTenant::class)->run($fx[0], fn () => Appointment::factory()->create([
        'staff_member_id' => $fx[1]->id, 'offer_id' => $fx[2]->id, 'customer_id' => $fx[3]->id, 'status' => $status,
        'starts_at' => $utc, 'ends_at' => CarbonImmutable::parse($utc)->addMinutes(30), 'blocked_until' => CarbonImmutable::parse($utc)->addMinutes(30),
        'price_minor' => $price,
    ]));
}

it('shows today\'s count, this month\'s earnings, awaiting payout and no-show rate', function () {
    $fx = paidFixture(); // now: Monday 2027-01-04 06:00 UTC
    paidOrder($fx); // ₺450 at 3% (Profesyonel) → ₺436,50 for the tenant, held
    apptOf($fx, '2027-01-02 08:00:00', AppointmentStatus::Completed); // ₺200 paid in the shop
    apptOf($fx, '2026-12-20 08:00:00', AppointmentStatus::NoShow);
    apptOf($fx, '2026-12-21 08:00:00', AppointmentStatus::Completed);
    apptOf($fx, '2026-12-22 08:00:00', AppointmentStatus::Completed);

    $earnings = app(Earnings::class);
    expect($earnings->thisMonth($fx[0]))->toBe(63650)
        ->and($earnings->awaitingPayout($fx[0]))->toBe(43650)
        ->and($earnings->noShowRate($fx[0]))->toBe(25);

    actAsEsnafFor($fx[0]);
    livewire(Today::class)->assertSee('₺636,50')->assertSee('₺436,50')->assertSee('%25');
});

it('counts by the tenant\'s day and month, not UTC', function () {
    $fx = paidFixture();
    $order = paidOrder($fx);
    app(CurrentTenant::class)->run($fx[0], fn () => $order->update(['paid_at' => '2027-01-31 21:30:00'])); // 1 Feb 00.30 Istanbul

    expect(app(Earnings::class)->thisMonth($fx[0], CarbonImmutable::parse('2027-01-31 20:00:00')))->toBe(0)
        ->and(app(Earnings::class)->thisMonth($fx[0], CarbonImmutable::parse('2027-02-01 09:00:00')))->toBe(43650);
});

it('shows "—" for the no-show rate without history', function () {
    [$tenant] = bookingFixture();

    expect(app(Earnings::class)->noShowRate($tenant))->toBeNull();
    actAsEsnafFor($tenant);
    livewire(Today::class)->assertSee('—');
});

it('shows the page link with a QR code', function () {
    [$tenant] = bookingFixture(['slug' => 'kadirberber']);
    actAsEsnafFor($tenant);

    livewire(Today::class)->assertSee('/kadirberber')->assertSee('<svg', false)->assertSee(__('panel.today.copy'));
});

it('hides money from staff', function () {
    $fx = paidFixture();
    paidOrder($fx);
    $staff = User::factory()->create();
    $staff->tenants()->attach($fx[0], ['role' => 'staff']);
    actAsEsnafFor($fx[0]);
    $this->actingAs($staff);

    livewire(Today::class)->assertDontSee('₺436,50')->assertDontSee(__('panel.today.recent_sales'));
});

it('lists today\'s appointments in time order and the last five sales', function () {
    $fx = paidFixture();
    apptOf($fx, '2027-01-04 12:00:00', AppointmentStatus::Confirmed);
    apptOf($fx, '2027-01-04 07:00:00', AppointmentStatus::Confirmed);
    apptOf($fx, '2027-01-05 07:00:00', AppointmentStatus::Confirmed); // tomorrow
    paidOrder($fx, '+905329990000', '2027-01-04 09:00:00');
    actAsEsnafFor($fx[0]);

    livewire(Today::class)->assertSeeInOrder(['10.00', '12.00', '15.00'])->assertDontSee('5 Oca');
    expect(app(CurrentTenant::class)->run($fx[0], fn () => Order::count()))->toBe(1);
});
