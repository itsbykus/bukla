<?php

use App\Filament\Esnaf\Resources\StaffMembers\Pages\CreateStaffMember;
use App\Models\StaffMember;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

use function Pest\Livewire\livewire;

// The page pre-check alone is check-then-act: two simultaneous saves could both pass it.
// The database enforces the plan limit, serialising writes per tenant.

it('refuses an active staff member beyond the limit at the database level', function () {
    actAsEsnaf(['plan_code' => 'baslangic']);
    StaffMember::factory()->create();

    expect(fn () => DB::transaction(fn () => StaffMember::factory()->create()))
        ->toThrow(QueryException::class, 'staff_limit_reached');
});

it('refuses re-activating beyond the limit at the database level', function () {
    actAsEsnaf(['plan_code' => 'baslangic']);
    StaffMember::factory()->create();
    $spare = StaffMember::factory()->create(['is_active' => false]);

    expect(fn () => DB::transaction(fn () => $spare->update(['is_active' => true])))
        ->toThrow(QueryException::class, 'staff_limit_reached');
});

it('still allows inactive staff and edits of active staff at the limit', function () {
    actAsEsnaf(['plan_code' => 'baslangic']);
    $active = StaffMember::factory()->create();
    StaffMember::factory()->create(['is_active' => false]);

    $active->update(['name' => 'Yeni ad']);

    expect(StaffMember::count())->toBe(2)->and($active->fresh()->name)->toBe('Yeni ad');
});

it('allows unlimited staff on the professional plan', function () {
    actAsEsnaf(['plan_code' => 'profesyonel']);
    StaffMember::factory()->count(12)->create();

    expect(StaffMember::where('is_active', true)->count())->toBe(12);
});

it('turns a limit hit that slipped past the pre-check into a form error', function () {
    actAsEsnaf(['plan_code' => 'standart']);
    StaffMember::factory()->count(4)->create();

    // A concurrent save fills the last seat after our page pre-check passed.
    $raced = false;
    StaffMember::creating(function (StaffMember $s) use (&$raced) {
        if (! $raced && $s->name === 'Beşinci') {
            $raced = true;
            DB::table('staff_members')->insert([
                'tenant_id' => $s->tenant_id ?? app(CurrentTenant::class)->id(),
                'name' => 'Rakip', 'is_active' => true, 'sort' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    });

    livewire(CreateStaffMember::class)
        ->fillForm(['name' => 'Beşinci', 'is_active' => true])
        ->call('create')
        ->assertHasFormErrors(['is_active']);
});
