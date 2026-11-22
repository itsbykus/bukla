<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Arr;

it('falls back to Turkish when an English key is missing', function () {
    app()->setLocale('en');

    expect(__('terms.customer.consulting'))->toBe('Danışan');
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
