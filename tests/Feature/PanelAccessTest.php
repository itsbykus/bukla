<?php

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;

function ownerOf(Tenant $tenant, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $user->tenants()->attach($tenant, ['role' => 'owner']);

    return $user;
}

it('sends guests to login', function () {
    $this->get('/admin')->assertRedirect();
    $this->get('/panel')->assertRedirect();
});

it('forbids non-superadmins from /admin', function () {
    $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
});

it('hides another tenant panel', function () {
    [$a, $b] = Tenant::factory()->count(2)->create();

    $this->actingAs(ownerOf($a))->get("/panel/{$b->slug}")->assertNotFound();
});

it('blocks a suspended tenant', function () {
    $t = Tenant::factory()->create(['status' => 'suspended']);

    $this->actingAs(ownerOf($t))->get("/panel/{$t->slug}")->assertNotFound();
});

it('opens own panel and sets tenant context', function () {
    $t = Tenant::factory()->create();

    $this->actingAs(ownerOf($t))->get("/panel/{$t->slug}")->assertOk();

    expect(app(CurrentTenant::class)->id())->toBe($t->id);
});

it('requires MFA setup for superadmins', function () {
    $this->actingAs(User::factory()->create(['is_superadmin' => true]))
        ->get('/admin')
        ->assertRedirectContains('multi-factor-authentication');
});
