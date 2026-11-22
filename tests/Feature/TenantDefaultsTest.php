<?php

use App\Filament\Esnaf\Pages\RegisterTenant;
use App\Models\StaffMember;
use App\Models\Tenant;
use App\Models\TenantProfile;
use App\Models\User;
use App\Models\WorkingHour;
use App\Tenancy\CurrentTenant;
use App\Tenancy\StaffLimit;
use App\Tenancy\TenantDefaults;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;

use function Pest\Livewire\livewire;

it('gives a newly registered tenant an owner staff member, working hours and a profile', function () {
    Filament::setCurrentPanel('esnaf');
    $owner = User::factory()->create(['name' => 'Kadir Yıldız']);
    $this->actingAs($owner);

    livewire(RegisterTenant::class)
        ->fillForm(['name' => 'Kadir Berber', 'profession' => 'berber', 'slug' => 'kadirberber'])
        ->call('register')
        ->assertHasNoFormErrors();

    $tenant = Tenant::where('slug', 'kadirberber')->sole();
    app(CurrentTenant::class)->set($tenant);

    $staff = StaffMember::sole();
    expect($staff->only(['name', 'user_id', 'is_active']))->toBe(['name' => 'Kadir Yıldız', 'user_id' => $owner->id, 'is_active' => true])
        ->and(WorkingHour::orderBy('weekday')->get()->map(fn ($h) => [$h->weekday, substr($h->starts_at, 0, 5), substr($h->ends_at, 0, 5)])->all())
        ->toBe([[1, '09:00', '18:00'], [2, '09:00', '18:00'], [3, '09:00', '18:00'], [4, '09:00', '18:00'], [5, '09:00', '18:00'], [6, '09:00', '18:00']])
        ->and(TenantProfile::sole()->headline)->toBe('Kadir Berber');
});

it('leaves no tenant context behind after applying defaults', function () {
    $tenant = Tenant::factory()->create();

    app(TenantDefaults::class)->apply($tenant, User::factory()->create());

    expect(app(CurrentTenant::class)->id())->toBeNull();
});

function activeStaff(Tenant $tenant, int $count): void
{
    app(CurrentTenant::class)->run($tenant, fn () => StaffMember::factory()->count($count)->create());
}

it('enforces the staff limit per plan', function (string $plan, int $existing, bool $canAdd) {
    $tenant = Tenant::factory()->create(['plan_code' => $plan]);
    activeStaff($tenant, $existing);

    expect(app(StaffLimit::class)->canAdd($tenant))->toBe($canAdd);
})->with([
    'starter, empty' => ['baslangic', 0, true],
    'starter, one' => ['baslangic', 1, false],
    'standard, four' => ['standart', 4, true],
    'standard, five' => ['standart', 5, false],
    'pro, twenty' => ['profesyonel', 20, true],
]);

it('does not count inactive staff', function () {
    $tenant = Tenant::factory()->create(['plan_code' => 'baslangic']);
    app(CurrentTenant::class)->run($tenant, fn () => StaffMember::factory()->create(['is_active' => false]));

    expect(app(StaffLimit::class)->canAdd($tenant))->toBeTrue();
});

it('explains the limit when activation is refused', function () {
    $tenant = Tenant::factory()->create(['plan_code' => 'baslangic']);
    activeStaff($tenant, 1);

    expect(fn () => app(StaffLimit::class)->assertCanActivate($tenant))
        ->toThrow(ValidationException::class, __('staff.limit_reached', ['limit' => 1]));
});
