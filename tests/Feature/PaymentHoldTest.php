<?php

use App\Booking\BookAppointment;
use App\Booking\CustomerData;
use App\Booking\SlotNotOffered;
use App\Enums\AppointmentStatus;
use App\Enums\LocationMode;
use App\Enums\OrderStatus;
use App\Filament\Esnaf\Resources\Appointments\Pages\CreateAppointment;
use App\Models\Appointment;
use App\Models\Order;
use App\Models\PayoutProfile;
use App\Payments\ReleaseExpiredHolds;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

use function Pest\Livewire\livewire;

function bookPaid(array $fx, string $utc = '2027-01-04 08:00:00', string $phone = '+905321234567', ?bool $collect = null): Appointment
{
    [$tenant, , $offer] = $fx;

    return app(CurrentTenant::class)->run($tenant, fn () => app(BookAppointment::class)->handle(
        $offer->fresh(), null, CarbonImmutable::parse($utc), new CustomerData('Zeynep', $phone), LocationMode::InPerson,
        collectPayment: $collect,
    ));
}

afterEach(fn () => Carbon::setTestNow());

it('holds a paid slot for 10 minutes as pending payment', function () {
    $appointment = bookPaid(paidFixture());

    expect($appointment->status)->toBe(AppointmentStatus::PendingPayment)
        ->and($appointment->hold_expires_at->equalTo(CarbonImmutable::parse('2027-01-04 06:10:00')))->toBeTrue()
        ->and($appointment->price_minor)->toBe(45000);
});

it('blocks the held time for other customers', function () {
    $fx = paidFixture();
    bookPaid($fx);

    // The held time is no longer offered (the sheet shows "Bu saat az önce doldu" for this reason).
    expect(fn () => bookPaid($fx, phone: '+905329998877'))
        ->toThrow(fn (SlotNotOffered $e) => expect($e->reason)->toBe(SlotNotOffered::TIME));
});

it('frees an expired hold for the next booking', function () {
    $fx = paidFixture();
    $first = bookPaid($fx);

    Carbon::setTestNow('2027-01-04 06:11:00');
    $second = bookPaid($fx, phone: '+905329998877');

    app(CurrentTenant::class)->set($fx[0]);
    expect($second->status)->toBe(AppointmentStatus::PendingPayment)
        ->and($first->fresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and($first->fresh()->cancellation_reason)->toBe('hold_expired')
        ->and($first->fresh()->hold_expires_at)->toBeNull();
});

it('releases expired holds in every tenant from the scheduler', function () {
    $a = paidFixture();
    $b = paidFixture();
    $heldA = bookPaid($a);
    $heldB = bookPaid($b);
    $order = app(CurrentTenant::class)->run($a[0], fn () => Order::factory()->create([
        'appointment_id' => $heldA->id, 'offer_id' => $a[2]->id, 'customer_id' => $heldA->customer_id,
    ]));
    $notYet = bookPaid($a, '2027-01-04 09:00:00', '+905321112233');

    Carbon::setTestNow('2027-01-04 06:10:30');
    $notYet->forceFill(['hold_expires_at' => now()->addMinutes(5)]);
    app(CurrentTenant::class)->run($a[0], fn () => $notYet->save());

    expect(app(ReleaseExpiredHolds::class)->handle())->toBe(2);

    app(CurrentTenant::class)->run($a[0], function () use ($heldA, $order, $notYet) {
        expect($heldA->fresh()->status)->toBe(AppointmentStatus::Cancelled)
            ->and($order->fresh()->status)->toBe(OrderStatus::Expired)
            ->and($notYet->fresh()->status)->toBe(AppointmentStatus::PendingPayment);
    });
    app(CurrentTenant::class)->run($b[0], fn () => expect($heldB->fresh()->status)->toBe(AppointmentStatus::Cancelled));

    $events = collect(app(Schedule::class)->events())->map->description;
    expect($events)->toContain('release-expired-holds');
});

it('refuses paid booking while payments are not enabled', function () {
    $fx = paidFixture();
    app(CurrentTenant::class)->run($fx[0], fn () => PayoutProfile::query()->update(['status' => 'rejected']));

    try {
        bookPaid($fx);
        $this->fail('expected SlotNotOffered');
    } catch (SlotNotOffered $e) {
        expect($e->reason)->toBe(SlotNotOffered::OFFER);
    }
});

it('books a paid service as confirmed when the esnaf enters it by hand', function () {
    [$tenant, $staff, $offer] = paidFixture();
    actAsEsnafFor($tenant);

    livewire(CreateAppointment::class)->fillForm([
        'offer_id' => $offer->id, 'staff_member_id' => $staff->id, 'date' => '2027-01-04', 'time' => '11:00',
        'location' => 'in_person', 'customer_name' => 'Telefonla Gelen', 'customer_phone' => '0532 765 43 21',
    ])->call('create')->assertHasNoFormErrors();

    $appointment = Appointment::where('booked_name', 'Telefonla Gelen')->sole();
    expect($appointment->status)->toBe(AppointmentStatus::Confirmed)->and($appointment->hold_expires_at)->toBeNull();
});

// Review I4: release must lock orders before appointments (the order CompleteCheckout uses) and skip busy ones.
it('locks orders before appointments when releasing holds', function () {
    $fx = paidFixture();
    $order = pendingOrder($fx);
    Carbon::setTestNow('2027-01-04 06:11:00');

    DB::enableQueryLog();
    app(CurrentTenant::class)->run($fx[0], fn () => app(ReleaseExpiredHolds::class)->handle());
    $sql = collect(DB::getQueryLog())->pluck('query')->map(fn ($q) => strtolower($q))->values();

    $orderLock = $sql->search(fn ($q) => str_contains($q, 'from "orders"') && str_contains($q, 'for update skip locked'));
    $appointmentWrite = $sql->search(fn ($q) => str_starts_with($q, 'update "appointments"'));
    expect($orderLock)->not->toBeFalse()->and($appointmentWrite)->not->toBeFalse()->and($orderLock)->toBeLessThan($appointmentWrite)
        ->and($sql->contains(fn ($q) => str_contains($q, 'from "appointments"') && str_contains($q, 'for update')))->toBeFalse();
    app(CurrentTenant::class)->run($fx[0], fn () => expect($order->fresh()->status)->toBe(OrderStatus::Expired));
});
