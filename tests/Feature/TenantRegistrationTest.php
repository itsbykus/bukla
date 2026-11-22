<?php

use App\Enums\MembershipRole;
use App\Enums\TenantStatus;
use App\Filament\Esnaf\Pages\RegisterTenant;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\SlugGenerator;
use Filament\Facades\Filament;

use function Pest\Livewire\livewire;

beforeEach(fn () => Filament::setCurrentPanel('esnaf'));

it('registers a tenant with defaults and an owner membership', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    livewire(RegisterTenant::class)
        ->fillForm(['name' => 'Dyt. Ayşe Yılmaz', 'profession' => 'diyetisyen', 'slug' => 'aysediyet'])
        ->call('register')
        ->assertHasNoFormErrors();

    $tenant = Tenant::where('slug', 'aysediyet')->sole();

    expect($tenant->only(['plan_code', 'locale', 'currency', 'timezone', 'country', 'status']))->toBe([
        'plan_code' => 'baslangic', 'locale' => 'tr', 'currency' => 'TRY',
        'timezone' => 'Europe/Istanbul', 'country' => 'TR', 'status' => TenantStatus::Active,
    ]);
    expect($user->tenants()->first()->pivot->role)->toBe(MembershipRole::Owner);
});

it('rejects a reserved slug on registration', function () {
    $this->actingAs(User::factory()->create());

    livewire(RegisterTenant::class)
        ->fillForm(['name' => 'X', 'profession' => 'berber', 'slug' => 'admin'])
        ->call('register')
        ->assertHasFormErrors(['slug']);
});

it('rejects a slug that is already taken', function () {
    Tenant::factory()->create(['slug' => 'kadirberber']);
    $this->actingAs(User::factory()->create());

    livewire(RegisterTenant::class)
        ->fillForm(['name' => 'Kadir', 'profession' => 'berber', 'slug' => 'kadirberber'])
        ->call('register')
        ->assertHasFormErrors(['slug']);
});

it('rejects a slug with characters outside a-z, 0-9 and dashes', function () {
    $this->actingAs(User::factory()->create());

    livewire(RegisterTenant::class)
        ->fillForm(['name' => 'Kadir', 'profession' => 'berber', 'slug' => 'Kadir Berber!'])
        ->call('register')
        ->assertHasFormErrors(['slug']);
});

it('appends a counter on collision', function () {
    Tenant::factory()->create(['slug' => 'kadir-berber']);

    expect(app(SlugGenerator::class)->unique('Kadir Berber'))->toBe('kadir-berber-2');
});

it('skips reserved words when generating', function () {
    expect(app(SlugGenerator::class)->unique('Mağaza'))->toBe('magaza-2');
});
