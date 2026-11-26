<?php

use App\Filament\Admin\Resources\DataRequests\Pages\ListDataRequests as AdminListDataRequests;
use App\Filament\Esnaf\Resources\DataRequests\DataRequestResource;
use App\Filament\Esnaf\Resources\DataRequests\Pages\ListDataRequests;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\DataRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use App\Tenancy\Rls;
use App\Tenancy\TenantScope;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;

use function Pest\Livewire\livewire;

beforeEach(fn () => Carbon::setTestNow('2027-01-04 06:00:00'));
afterEach(fn () => Carbon::setTestNow());

/** An open erasure request of Zeynep (+905321234567), made $daysAgo days ago. */
function erasureRequest(Tenant $tenant, int $daysAgo = 1): DataRequest
{
    return app(CurrentTenant::class)->run($tenant, function () use ($daysAgo) {
        $customer = Customer::factory()->create(['phone' => '+905321234567', 'name' => 'Zeynep Kaya']);

        return DataRequest::create(['customer_id' => $customer->id, 'type' => 'erase', 'requested_at' => now()->subDays($daysAgo)]);
    });
}

it('lets the owner erase a requested customer', function () {
    [$tenant] = bookingFixture();
    $request = erasureRequest($tenant);
    actAsEsnafFor($tenant);

    livewire(ListDataRequests::class)->assertCanSeeTableRecords([$request])->assertSee('Zeynep Kaya')->assertSee('02.02.2027')
        ->callTableAction('erase', $request)->assertHasNoTableActionErrors();

    expect($request->fresh()->status)->toBe('done')
        ->and($request->customer->fresh()->name)->toBe(__('kvkk.erased_name'));
});

it('explains why erasure is refused', function () {
    [$tenant, $staff, $offer] = bookingFixture();
    $request = erasureRequest($tenant);
    app(CurrentTenant::class)->run($tenant, function () use ($request, $staff, $offer) {
        $start = CarbonImmutable::parse('2027-01-06 08:00');
        Appointment::factory()->create(['staff_member_id' => $staff->id, 'offer_id' => $offer->id, 'customer_id' => $request->customer_id,
            'starts_at' => $start, 'ends_at' => $start->addMinutes(30), 'blocked_until' => $start->addMinutes(30)]);
    });
    actAsEsnafFor($tenant);

    livewire(ListDataRequests::class)->callTableAction('erase', $request)->assertNotified(__('kvkk.open_items.future_appointments'));

    expect($request->fresh()->status)->toBe('open');
});

it('lets the owner reject with a reason', function () {
    [$tenant] = bookingFixture();
    $request = erasureRequest($tenant);
    actAsEsnafFor($tenant);

    livewire(ListDataRequests::class)->callTableAction('reject', $request, data: ['reason' => ''])->assertHasTableActionErrors(['reason']);
    livewire(ListDataRequests::class)->callTableAction('reject', $request, data: ['reason' => 'Faturası açık işlem var.'])->assertHasNoTableActionErrors();

    expect($request->fresh()->status)->toBe('rejected')->and($request->fresh()->reject_reason)->toBe('Faturası açık işlem var.')
        ->and($request->customer->fresh()->name)->toBe('Zeynep Kaya');
});

it('hides data requests from staff', function () {
    [$tenant] = bookingFixture();
    actAsEsnafFor($tenant);
    $staff = User::factory()->create();
    $staff->tenants()->attach($tenant, ['role' => 'staff']);
    $this->actingAs($staff);

    expect(DataRequestResource::canAccess())->toBeFalse();
});

it('shows overdue requests to the superadmin', function () {
    [$a] = bookingFixture();
    [$b] = bookingFixture();
    $late = erasureRequest($a, 31);
    $fresh = erasureRequest($b, 2);
    app(CurrentTenant::class)->clear();
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['is_superadmin' => true]), 'admin');
    Rls::setBypass(true); // what the admin panel's BypassRls middleware does

    $all = DataRequest::withoutGlobalScope(TenantScope::class)->get();
    livewire(AdminListDataRequests::class)->assertCanSeeTableRecords($all)->assertDontSee('Zeynep Kaya')
        ->filterTable('overdue')->assertCanSeeTableRecords([$late])->assertCanNotSeeTableRecords([$fresh]);
});

// Faz 11 final review: the due date sits next to the requested date, so both are in Istanbul time.
it('shows the due date in Istanbul time to the superadmin', function () {
    [$tenant] = bookingFixture();
    $request = erasureRequest($tenant);
    app(CurrentTenant::class)->run($tenant, fn () => $request->update(['requested_at' => '2027-01-04 23:30:00'])); // UTC
    $due = CarbonImmutable::parse('2027-01-04 23:30:00', 'UTC')->addDays((int) config('legal.request_days'));
    app(CurrentTenant::class)->clear();
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['is_superadmin' => true]), 'admin');
    Rls::setBypass(true);

    livewire(AdminListDataRequests::class)->assertSee($due->setTimezone('Europe/Istanbul')->format('d.m.Y'))
        ->assertDontSee($due->format('d.m.Y'));
});
