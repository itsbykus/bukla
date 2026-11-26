<?php

use App\Enums\TenantStatus;
use App\Filament\Admin\Resources\Tenants\Pages\ListTenants;
use App\Filament\Admin\Widgets\PlatformStats;
use App\Filament\Esnaf\Pages\RegisterTenant;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\PlanSeeder;
use Filament\Facades\Filament;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->seed(PlanSeeder::class);
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->admin = User::factory()->create(['is_superadmin' => true]), 'admin');
});

it('lists tenants across all tenants', function () {
    $tenants = Tenant::factory()->count(3)->create();

    livewire(ListTenants::class)->assertCanSeeTableRecords($tenants);
});

it('shows dates in Istanbul time', function () {
    Tenant::factory()->create(['created_at' => '2027-01-04 23:30:00']); // UTC

    livewire(ListTenants::class)->assertSee('05.01.2027 02:30')->assertDontSee('04.01.2027 23:30');
});

it('searches tenants by slug', function () {
    $hit = Tenant::factory()->create(['slug' => 'kadirberber']);
    $miss = Tenant::factory()->create(['slug' => 'aysediyet']);

    livewire(ListTenants::class)->searchTable('kadir')
        ->assertCanSeeTableRecords([$hit])
        ->assertCanNotSeeTableRecords([$miss]);
});

it('suspends a tenant, logs it and locks the owner out', function () {
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    $owner->tenants()->attach($tenant, ['role' => 'owner']);

    livewire(ListTenants::class)->callTableAction('suspend', $tenant);

    expect($tenant->fresh()->status)->toBe(TenantStatus::Suspended);
    expect(AuditLog::where([
        'action' => 'tenant.suspended', 'subject_id' => $tenant->id, 'actor_id' => $this->admin->id,
    ])->exists())->toBeTrue();

    $this->actingAs($owner, 'web')->get("/panel/{$tenant->slug}")->assertNotFound();
});

it('reactivates a suspended tenant and logs it', function () {
    $tenant = Tenant::factory()->create(['status' => 'suspended']);

    livewire(ListTenants::class)->callTableAction('activate', $tenant);

    expect($tenant->fresh()->status)->toBe(TenantStatus::Active)
        ->and(AuditLog::where(['action' => 'tenant.activated', 'subject_id' => $tenant->id])->exists())->toBeTrue();
});

it('hides suspend for already suspended tenants', function () {
    $tenant = Tenant::factory()->create(['status' => 'suspended']);

    livewire(ListTenants::class)->assertTableActionHidden('suspend', $tenant);
});

it('logs tenant registration', function () {
    Filament::setCurrentPanel('esnaf');
    $this->actingAs(User::factory()->create(), 'web');

    livewire(RegisterTenant::class)
        ->fillForm(['name' => 'Kadir Berber', 'profession' => 'berber', 'slug' => 'kadirberber'])
        ->call('register');

    expect(AuditLog::where('action', 'tenant.registered')->count())->toBe(1);
});

it('counts active tenants and this month registrations', function () {
    Tenant::factory()->count(2)->create();
    Tenant::factory()->create(['status' => 'suspended']);
    Tenant::factory()->create(['created_at' => now()->subMonths(2)]);

    livewire(PlatformStats::class)
        ->assertSee(__('admin.stats.active_tenants'))
        ->assertSeeInOrder([__('admin.stats.active_tenants'), '3'])
        ->assertSeeInOrder([__('admin.stats.new_this_month'), '3']);
});
