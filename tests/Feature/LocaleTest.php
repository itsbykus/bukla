<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Arr;

it('falls back to Turkish when an English key is missing', function () {
    app()->setLocale('en');

    expect(__('terms.customer.consulting'))->toBe('Danışan');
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

it('has no English key that Turkish lacks', function () {
    $files = glob(lang_path('en/*.php'));
    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        $en = Arr::dot(require $file);
        $tr = Arr::dot(require lang_path('tr/'.basename($file)));

        expect(array_diff_key($en, $tr))->toBe([]);
    }
});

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

    expect(__('validation.required', ['attribute' => 'ad']))->toBe('ad alanı zorunludur.')
        ->and(__('validation.max.string', ['attribute' => 'ad', 'max' => 60]))->toBe('ad en fazla 60 karakter olabilir.')
        ->and(__('auth.failed'))->toBe('E-posta ya da şifre hatalı.')
        ->and(__('passwords.sent'))->toBe('Şifre sıfırlama linkini e-postana gönderdik.');

    foreach (['validation', 'auth', 'passwords', 'pagination'] as $file) {
        $en = Arr::dot(require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$file}.php"));
        expect(array_keys(Arr::dot(require lang_path("tr/{$file}.php"))))->toEqualCanonicalizing(array_keys($en));
    }
});
