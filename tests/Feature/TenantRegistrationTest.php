<?php

use App\Enums\MembershipRole;
use App\Enums\TenantStatus;
use App\Filament\Esnaf\Pages\Auth\Register;
use App\Filament\Esnaf\Pages\RegisterTenant;
use App\Legal\LegalDocuments;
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

// M6: suspension must not be sidestepped by opening a new business.
it('shows a suspension notice instead of the registration form to suspended owners', function () {
    $user = User::factory()->create();
    $user->tenants()->attach(Tenant::factory()->create(['status' => 'suspended']), ['role' => 'owner']);

    $this->actingAs($user)->get('/panel/new')
        ->assertForbidden()
        ->assertSee(__('tenants.suspended_notice'));
});

it('refuses registration if the user gets suspended while the form is open', function () {
    $existing = Tenant::factory()->create();
    $user = User::factory()->create();
    $user->tenants()->attach($existing, ['role' => 'owner']);
    $this->actingAs($user);

    $form = livewire(RegisterTenant::class)
        ->fillForm(['name' => 'Yeni', 'profession' => 'berber', 'slug' => 'yeni-isletme']);
    $existing->changeStatus(TenantStatus::Suspended);

    $form->call('register')->assertForbidden();

    expect(Tenant::where('slug', 'yeni-isletme')->exists())->toBeFalse();
});

it('still lets users without a suspended business register', function () {
    $this->actingAs(User::factory()->create())->get('/panel/new')->assertOk();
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

// I2: a slug equal to a static panel route segment would shadow that route.
it('reserves every static first segment of the esnaf panel routes', function () {
    $segments = collect(app('router')->getRoutes()->getRoutes())
        ->map(fn ($route) => $route->uri())
        ->filter(fn (string $uri) => str_starts_with($uri, 'panel/'))
        ->map(fn (string $uri) => explode('/', substr($uri, strlen('panel/')))[0])
        ->reject(fn (string $segment) => str_starts_with($segment, '{'))
        ->unique()->values();

    expect($segments)->toContain('new');
    foreach ($segments as $segment) {
        expect(SlugGenerator::isReserved($segment))->toBeTrue("'{$segment}' must be reserved");
    }
});

it('never suggests "new"', function () {
    expect(app(SlugGenerator::class)->unique('New'))->not->toBe('new');
});

// I3: suggestions must satisfy the form's own rules (3-40 chars, pattern).
it('suggests valid slugs for awkward names', function (string $name) {
    $slug = app(SlugGenerator::class)->unique($name);

    expect(strlen($slug))->toBeGreaterThanOrEqual(3)->toBeLessThanOrEqual(40)
        ->and(preg_match(SlugGenerator::PATTERN, $slug))->toBe(1);
})->with([
    'empty after transliteration' => '!!!',
    'two letters' => 'Ab',
    'one letter' => 'Ğ',
    'very long' => 'Dr. İlker Öztürk Diyetisyen ve Beslenme Danışmanlığı Merkezi Ankara',
]);

it('keeps the counter suffix within 40 characters', function () {
    $name = str_repeat('uzunisim ', 10);
    $first = app(SlugGenerator::class)->unique($name);
    Tenant::factory()->create(['slug' => $first]);

    $second = app(SlugGenerator::class)->unique($name);

    expect($second)->not->toBe($first)->and(strlen($second))->toBeLessThanOrEqual(40);
});

it('skips reserved words when generating', function () {
    expect(app(SlugGenerator::class)->unique('Mağaza'))->toBe('magaza-2');
});

it('requires accepting the terms to register', function () {
    $form = ['name' => 'Ayşe', 'email' => 'ayse@example.com', 'password' => 'gizli-parola-123', 'passwordConfirmation' => 'gizli-parola-123'];

    livewire(Register::class)->fillForm($form)->call('register')->assertHasFormErrors(['terms']);
    expect(User::query()->where('email', 'ayse@example.com')->exists())->toBeFalse();

    livewire(Register::class)->assertSee(route('legal.show', 'kullanim-sartlari'))->assertSee(route('legal.show', 'veri-isleme'))
        ->assertSee(route('legal.show', 'aydinlatma'))
        ->fillForm($form + ['terms' => true])->call('register')->assertHasNoFormErrors();

    $user = User::query()->where('email', 'ayse@example.com')->sole();
    expect($user->terms_version)->toBe(LegalDocuments::version('kullanim-sartlari').'+'.LegalDocuments::version('veri-isleme'))
        ->and($user->terms_accepted_at)->not->toBeNull()
        ->and($user->terms_ip)->toBe('127.0.0.1');
});
