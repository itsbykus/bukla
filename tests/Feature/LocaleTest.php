<?php

use App\Filament\Esnaf\Pages\RegisterTenant;
use App\Filament\Pages\EditProfile;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;

use function Pest\Livewire\livewire;

it('falls back to Turkish when an English key is missing', function () {
    Lang::addLines(['terms.only_tr' => 'Yalnız TR'], 'tr');
    app()->setLocale('en');

    expect(__('terms.only_tr'))->toBe('Yalnız TR');
});

// I5: the Turkish fallback must not depend on deployment env vars.
it('defaults to Turkish even when the environment says otherwise', function () {
    $_ENV['APP_LOCALE'] = $_SERVER['APP_LOCALE'] = 'en';
    $_ENV['APP_FALLBACK_LOCALE'] = $_SERVER['APP_FALLBACK_LOCALE'] = 'en';

    try {
        $config = require config_path('app.php');
    } finally {
        unset($_ENV['APP_LOCALE'], $_SERVER['APP_LOCALE'], $_ENV['APP_FALLBACK_LOCALE'], $_SERVER['APP_FALLBACK_LOCALE']);
    }

    expect($config['fallback_locale'])->toBe('tr');
});

dataset('lang files', fn () => collect(glob(__DIR__.'/../../lang/tr/*.php')) // the app isn't booted yet when datasets load
    ->map(fn ($f) => basename($f, '.php'))
    ->reject(fn ($f) => in_array($f, ['validation', 'auth', 'passwords', 'pagination'], true)) // English ones come from the framework
    ->mapWithKeys(fn ($f) => [$f => [$f]])->all());

// A dropped or misspelt :placeholder or {{n}} would send customers a message with a hole in it.
it('has the same keys and placeholders in English', function (string $file) {
    $tr = Arr::dot(require lang_path("tr/{$file}.php"));
    $en = Arr::dot(require lang_path("en/{$file}.php"));
    $marks = fn (string $s) => collect([...preg_match_all('/(?<![A-Za-z0-9]):[a-z_]+/', $s, $a) ? $a[0] : [], ...preg_match_all('/\{\{\d+\}\}/', $s, $b) ? $b[0] : []])->unique()->sort()->values()->all();

    expect(array_keys($en))->toEqualCanonicalizing(array_keys($tr));
    foreach ($tr as $key => $text) {
        expect($marks((string) $en[$key]))->toBe($marks((string) $text), "{$file}.{$key}");
    }
})->with('lang files');

it('renders the esnaf panel in the user locale', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['locale' => 'en']);
    $user->tenants()->attach($tenant, ['role' => 'owner']);

    $this->actingAs($user)->get("/panel/{$tenant->slug}")->assertOk();

    expect(app()->getLocale())->toBe('en');
});

it('ignores an unsupported user locale', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['locale' => 'xx']);
    $user->tenants()->attach($tenant, ['role' => 'owner']);

    $this->actingAs($user)->get("/panel/{$tenant->slug}")->assertOk();

    expect(app()->getLocale())->toBe('tr');
});

it('has Turkish framework messages', function () {
    app()->setLocale('tr');

    expect(__('validation.required', ['attribute' => 'ad']))->toBe('Ad alanı zorunludur.')
        ->and(__('validation.max.string', ['attribute' => 'ad', 'max' => 60]))->toBe('Ad en fazla 60 karakter olabilir.')
        ->and(__('auth.failed'))->toBe('E-posta ya da şifre hatalı.')
        ->and(__('passwords.sent'))->toBe('Şifre sıfırlama linkini e-postana gönderdik.');

    foreach (['validation', 'auth', 'passwords', 'pagination'] as $file) {
        $en = Arr::dot(require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$file}.php"));
        expect(array_keys(Arr::dot(require lang_path("tr/{$file}.php"))))->toEqualCanonicalizing(array_keys($en));
    }
});

it('saves the panel language from the profile', function () {
    $tenant = Tenant::factory()->create();
    $user = actAsEsnafFor($tenant);

    livewire(EditProfile::class)->fillForm(['locale' => 'en'])->call('save')->assertHasNoFormErrors();

    expect($user->fresh()->locale)->toBe('en');
});

it('rejects an unsupported panel language', function () {
    $tenant = Tenant::factory()->create();
    $user = actAsEsnafFor($tenant);

    livewire(EditProfile::class)->fillForm(['locale' => 'xx'])->call('save')->assertHasFormErrors(['locale']);

    expect($user->fresh()->locale)->toBe('tr');
});

it('opens a new business in the owner\'s language', function () {
    Filament::setCurrentPanel('esnaf');
    $this->actingAs(User::factory()->create(['locale' => 'en']));

    livewire(RegisterTenant::class)
        ->fillForm(['name' => 'Kadir Berber', 'profession' => 'berber', 'slug' => 'kadirberber'])
        ->call('register')->assertHasNoFormErrors();

    expect(Tenant::where('slug', 'kadirberber')->sole()->locale)->toBe('en');
});
