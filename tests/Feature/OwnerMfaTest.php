<?php

use App\Auth\Impersonation;
use App\Filament\Esnaf\Pages\OwnPaymentSettings;
use App\Filament\Esnaf\Pages\PayoutSettings;
use App\Filament\Esnaf\Pages\SetupWizard;
use App\Filament\Esnaf\Pages\Today;
use App\Models\PayoutProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use App\Tenancy\TenantDefaults;
use Filament\Facades\Filament;

function mfaSetupUrl(): string
{
    return Filament::getPanel('esnaf')->getSetUpRequiredMultiFactorAuthenticationUrl();
}

function withPayoutDetails(Tenant $tenant): void
{
    app(CurrentTenant::class)->run($tenant, fn () => PayoutProfile::factory()->create());
}

it('requires 2FA for an owner with payout details but not for staff or a new owner', function () {
    [$tenant] = bookingFixture(['plan_code' => 'profesyonel']);
    $owner = actAsEsnafFor($tenant);
    $today = Today::getUrl(panel: 'esnaf', tenant: $tenant);

    $this->get($today)->assertOk(); // a new owner: no payout details yet

    withPayoutDetails($tenant);
    $this->get($today)->assertRedirect(mfaSetupUrl());

    $staff = User::factory()->create();
    $staff->tenants()->attach($tenant, ['role' => 'staff']);
    $this->actingAs($staff)->get($today)->assertOk();

    $owner->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    $this->actingAs($owner)->get($today)->assertOk();
});

it('does not ask for 2FA while a superadmin views the panel', function () {
    [$tenant] = bookingFixture();
    $owner = User::factory()->create();
    $owner->tenants()->attach($tenant, ['role' => 'owner']);
    withPayoutDetails($tenant);
    $admin = User::factory()->create(['is_superadmin' => true]);
    $this->actingAs($admin, 'admin');
    Impersonation::start($admin, $tenant);

    $this->get(Today::getUrl(panel: 'esnaf', tenant: $tenant))->assertOk();
});

it('asks for 2FA before payout details are entered', function () {
    [$tenant] = bookingFixture(['plan_code' => 'profesyonel']);
    actAsEsnafFor($tenant);

    $this->get(PayoutSettings::getUrl(panel: 'esnaf', tenant: $tenant))->assertRedirect(mfaSetupUrl());
    $this->get(OwnPaymentSettings::getUrl(panel: 'esnaf', tenant: $tenant))->assertRedirect(mfaSetupUrl());
    $this->get(mfaSetupUrl())->assertOk()->assertSee(__('panel.mfa.payout_note'));
});

it('still lets a new owner finish setup without 2FA', function () {
    $tenant = Tenant::factory()->create(['slug' => 'yeni-berber', 'setup_completed_at' => null]);
    $owner = actAsEsnafFor($tenant);
    app(TenantDefaults::class)->apply($tenant, $owner);

    $this->get(SetupWizard::getUrl(panel: 'esnaf', tenant: $tenant))->assertOk();
});
