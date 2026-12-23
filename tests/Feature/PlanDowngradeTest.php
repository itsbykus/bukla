<?php

use App\Billing\ApplyPlanLimits;
use App\Booking\AvailabilityService;
use App\Enums\Feature;
use App\Enums\OfferType;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\StaffMember;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkingHour;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

afterEach(fn () => Carbon::setTestNow());

/** Profesyonel tenant with three active staff: an extra one first (lowest id), then the owner's, then another. */
function threeStaff(): array
{
    Carbon::setTestNow('2027-01-04 06:00:00'); // Monday 09.00 Istanbul
    [$tenant, $first, $offer] = bookingFixture();
    $owner = User::factory()->create();
    $owner->tenants()->attach($tenant, ['role' => 'owner']);

    [$ownStaff, $third] = app(CurrentTenant::class)->run($tenant, function () use ($owner, $offer) {
        $ownStaff = StaffMember::factory()->create(['name' => 'Sahip', 'user_id' => $owner->id]);
        $third = StaffMember::factory()->create(['name' => 'Üçüncü']);
        foreach ([$ownStaff, $third] as $staff) {
            foreach (range(1, 6) as $weekday) {
                WorkingHour::create(['staff_member_id' => $staff->id, 'weekday' => $weekday, 'starts_at' => '09:00', 'ends_at' => '18:00']);
            }
            $offer->staffMembers()->attach($staff);
        }

        return [$ownStaff, $third];
    });

    return [$tenant, $offer, $first, $ownStaff, $third];
}

function activeStaffNames(Tenant $tenant): array
{
    return app(CurrentTenant::class)->run($tenant, fn () => StaffMember::query()->where('is_active', true)->orderBy('id')->pluck('name')->all());
}

it('deactivates staff above the new limit, owner first kept', function () {
    [$tenant] = threeStaff();

    $tenant->changePlan('baslangic');

    expect(activeStaffNames($tenant))->toBe(['Sahip'])
        ->and(app(CurrentTenant::class)->run($tenant, fn () => StaffMember::count()))->toBe(3);

    // Standart (5) keeps everyone; a second run has nothing left to do.
    expect(app(ApplyPlanLimits::class)->handle($tenant->fresh()))->toBe(0);
});

it('returns how many staff it deactivated', function () {
    [$tenant] = threeStaff();
    $tenant->forceFill(['plan_code' => 'baslangic'])->save(); // plan row changed without changePlan

    expect(app(ApplyPlanLimits::class)->handle($tenant))->toBe(2)
        ->and(activeStaffNames($tenant))->toBe(['Sahip']);
});

it('keeps the future appointments of deactivated staff', function () {
    [$tenant, $offer, $first] = threeStaff();
    $appointment = app(CurrentTenant::class)->run($tenant, fn () => Appointment::factory()->create([
        'staff_member_id' => $first->id, 'offer_id' => $offer->id, 'customer_id' => Customer::factory()->create()->id,
        'starts_at' => '2027-01-05 08:00:00', 'ends_at' => '2027-01-05 08:30:00', 'blocked_until' => '2027-01-05 08:30:00',
        'status' => 'confirmed',
    ]));

    $tenant->changePlan('baslangic');

    app(CurrentTenant::class)->run($tenant, function () use ($appointment, $offer, $first) {
        expect($appointment->fresh()->status->value)->toBe('confirmed')
            ->and(app(AvailabilityService::class)->slots($offer->fresh(), CarbonImmutable::parse('2027-01-05'), $first->fresh()))->toBe([]);
    });
});

it('does not reactivate staff on upgrade', function () {
    [$tenant] = threeStaff();
    $tenant->changePlan('baslangic');

    $tenant->fresh()->changePlan('profesyonel');

    expect(activeStaffNames($tenant))->toBe(['Sahip']);
});

it('shows the branding again after a downgrade', function () {
    [$tenant] = threeStaff();
    $tenant->changePlan('standart');
    app(CurrentTenant::class)->clear();
    $this->get(tenantUrl($tenant->slug))->assertOk()->assertDontSee(__('bukla.built_with', ['brand' => mb_strtolower(config('bukla.name'))]));

    $tenant->fresh()->changePlan('baslangic');
    app(CurrentTenant::class)->clear();
    $this->get(tenantUrl($tenant->slug))->assertOk()->assertSee(__('bukla.built_with', ['brand' => mb_strtolower(config('bukla.name'))]));
});

it('maps every offer type to one feature', function () {
    expect(collect(OfferType::cases())->mapWithKeys(fn (OfferType $t) => [$t->value => $t->feature()])->all())->toBe([
        'service' => null,
        'package' => Feature::SessionPackages,
        'membership' => Feature::Memberships,
        'digital' => Feature::DigitalProducts,
    ]);
});
