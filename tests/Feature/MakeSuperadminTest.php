<?php

use App\Models\User;

it('creates a superadmin when the email is new', function () {
    $this->artisan('platform:superadmin', ['email' => 'kurucu@example.com', '--name' => 'Kurucu'])
        ->assertSuccessful();

    expect(User::where('email', 'kurucu@example.com')->sole()->is_superadmin)->toBeTrue();
});

it('promotes an existing user', function () {
    $user = User::factory()->create(['is_superadmin' => false]);

    $this->artisan('platform:superadmin', ['email' => $user->email])->assertSuccessful();

    expect($user->fresh()->is_superadmin)->toBeTrue();
});
