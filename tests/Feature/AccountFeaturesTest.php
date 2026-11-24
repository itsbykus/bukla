<?php

use App\Auth\RequireOwnerMfa;
use App\Models\Tenant;
use App\Models\User;

// I7: users can change the password they were given.
it('gives the superadmin a profile page', function () {
    expect(app('router')->has('filament.admin.auth.profile'))->toBeTrue();
});

it('gives the esnaf a profile page', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create();
    $user->tenants()->attach($tenant, ['role' => 'owner']);

    $this->actingAs($user)
        ->get(route('filament.esnaf.auth.profile', ['tenant' => $tenant->slug]))
        ->assertOk();
});

// I8: spec §13, two-step verification for the esnaf owner. Faz 8: required only once payout details
// exist, decided per person by RequireOwnerMfa (behaviour in OwnerMfaTest).
it('offers app MFA on the esnaf panel and leaves the requirement to RequireOwnerMfa', function () {
    $panel = filament()->getPanel('esnaf');

    expect($panel->hasMultiFactorAuthentication())->toBeTrue()
        ->and($panel->isMultiFactorAuthenticationRequired())->toBeTrue()
        ->and($panel->getMultiFactorAuthenticationRequiredMiddleware())->toBe(RequireOwnerMfa::class);
});

// M14 (re-graded): forgotten passwords and e-mail squatting.
it('lets an esnaf request a password reset', function () {
    $this->get(route('filament.esnaf.auth.password-reset.request'))->assertOk();
});

it('sends unverified esnaf users to e-mail verification', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->unverified()->create();
    $user->tenants()->attach($tenant, ['role' => 'owner']);

    $this->actingAs($user)->get("/panel/{$tenant->slug}")
        ->assertRedirectContains('email-verification');
});
