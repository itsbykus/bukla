<?php

use App\Models\Customer;
use App\Models\Offer;
use App\Models\StaffMember;
use App\Models\Tenant;
use App\Models\WorkingHour;
use App\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->afterEach(function () {
        if (app()->bound(CurrentTenant::class)) {
            app(CurrentTenant::class)->clear();
        }
    })
    ->in('Feature');

/**
 * A tenant with one staff member (Mon–Sat 09:00–18:00), one 30-minute unpaid in-person
 * service linked to that staff member, and one customer. Leaves no tenant context set.
 *
 * @return array{0: Tenant, 1: StaffMember, 2: Offer, 3: Customer}
 */
function bookingFixture(array $tenantAttributes = []): array
{
    $tenant = Tenant::factory()->create($tenantAttributes);

    return app(CurrentTenant::class)->run($tenant, function () use ($tenant) {
        $staff = StaffMember::factory()->create(['name' => 'Kadir']);
        foreach (range(1, 6) as $weekday) {
            WorkingHour::create([
                'staff_member_id' => $staff->id, 'weekday' => $weekday, 'starts_at' => '09:00', 'ends_at' => '18:00',
            ]);
        }
        $offer = Offer::factory()->create(['duration_minutes' => 30, 'buffer_minutes' => 0]);
        $offer->staffMembers()->attach($staff);
        $customer = Customer::factory()->create();

        return [$tenant, $staff, $offer, $customer];
    });
}
