<?php

use App\Filament\Esnaf\Resources\StaffMembers\Pages\CreateStaffMember;
use App\Filament\Esnaf\Resources\StaffMembers\Pages\EditStaffMember;
use App\Filament\Esnaf\Resources\StaffMembers\Pages\ListStaffMembers;
use App\Models\StaffMember;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkingHour;
use App\Tenancy\CurrentTenant;
use Filament\Facades\Filament;

use function Pest\Livewire\livewire;

/** Signs in as the owner of a new tenant inside the esnaf panel (livewire tests skip panel middleware). */
function actAsEsnaf(array $tenantAttributes = []): Tenant
{
    $tenant = Tenant::factory()->create($tenantAttributes);
    $owner = User::factory()->create();
    $owner->tenants()->attach($tenant, ['role' => 'owner']);
    test()->actingAs($owner);
    Filament::setCurrentPanel('esnaf');
    Filament::setTenant($tenant);
    app(CurrentTenant::class)->set($tenant);

    return $tenant;
}

it('creates a staff member with working hours', function () {
    $tenant = actAsEsnaf(['plan_code' => 'standart']);

    livewire(CreateStaffMember::class)
        ->fillForm([
            'name' => 'Emre',
            'is_active' => true,
            'workingHours' => [
                ['weekday' => 1, 'starts_at' => '10:00', 'ends_at' => '19:00'],
                ['weekday' => 2, 'starts_at' => '10:00', 'ends_at' => '19:00'],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $staff = StaffMember::where('name', 'Emre')->sole();
    expect($staff->tenant_id)->toBe($tenant->id)
        ->and(WorkingHour::where('staff_member_id', $staff->id)->count())->toBe(2);
});

it('rejects a working range that ends before it starts', function () {
    actAsEsnaf();

    livewire(CreateStaffMember::class)
        ->fillForm(['name' => 'Emre', 'is_active' => true, 'workingHours' => [['weekday' => 1, 'starts_at' => '19:00', 'ends_at' => '10:00']]])
        ->call('create')
        ->assertHasFormErrors();
});

it('never lists or opens another tenant\'s staff', function () {
    $other = Tenant::factory()->create();
    $foreign = app(CurrentTenant::class)->run($other, fn () => StaffMember::factory()->create(['name' => 'Yabancı']));
    actAsEsnaf();
    $own = StaffMember::factory()->create(['name' => 'Bizim']);

    livewire(ListStaffMembers::class)->assertCanSeeTableRecords([$own])->assertCanNotSeeTableRecords([$foreign]);
    livewire(EditStaffMember::class, ['record' => $foreign->getRouteKey()])->assertNotFound();
});

it('refuses an active staff member beyond the plan limit', function () {
    actAsEsnaf(['plan_code' => 'baslangic']);
    StaffMember::factory()->create();

    livewire(CreateStaffMember::class)
        ->fillForm(['name' => 'İkinci', 'is_active' => true])
        ->call('create')
        ->assertHasFormErrors(['is_active']);

    expect(StaffMember::count())->toBe(1);
});

it('allows an inactive staff member beyond the limit but not activating it', function () {
    actAsEsnaf(['plan_code' => 'baslangic']);
    StaffMember::factory()->create();
    $spare = StaffMember::factory()->create(['is_active' => false]);

    livewire(EditStaffMember::class, ['record' => $spare->getRouteKey()])
        ->fillForm(['is_active' => true])
        ->call('save')
        ->assertHasFormErrors(['is_active']);

    expect($spare->fresh()->is_active)->toBeFalse();
});

it('uses profession wording in the list title', function (string $profession, string $title) {
    actAsEsnaf(['profession' => $profession]);

    livewire(ListStaffMembers::class)->assertSee($title);
})->with([['berber', 'Ustalar'], ['diyetisyen', 'Uzmanlar']]);
