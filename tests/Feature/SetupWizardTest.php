<?php

use App\Filament\Esnaf\Pages\SetupWizard;
use App\Filament\Esnaf\Pages\Today;
use App\Models\Offer;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkingHour;
use App\Tenancy\CurrentTenant;
use App\Tenancy\TenantDefaults;

use function Pest\Livewire\livewire;

/** A tenant straight after sign-up: defaults applied, wizard not done. */
function freshSignup(): Tenant
{
    $tenant = Tenant::factory()->create(['slug' => 'yeni-berber', 'setup_completed_at' => null]);
    $owner = actAsEsnafFor($tenant);
    app(TenantDefaults::class)->apply($tenant, $owner);

    return $tenant;
}

it('takes a new tenant from registration to a live page in three steps', function () {
    $tenant = freshSignup();

    livewire(SetupWizard::class)->assertSet('step', 1)
        ->fillForm(['name' => 'Saç kesimi', 'duration_minutes' => 45, 'price_minor' => '350'])->call('saveService')
        ->assertHasNoFormErrors()->assertSet('step', 2)
        ->fillForm(['weekdays' => [2, 3, 4, 5, 6], 'opens' => '10:00', 'closes' => '20:00'])->call('saveHours')
        ->assertHasNoFormErrors()->assertSet('step', 3)->assertSee('/yeni-berber')->assertSee('<svg', false)
        ->call('finish')->assertRedirect(Today::getUrl(tenant: $tenant));

    expect($tenant->fresh()->setup_completed_at)->not->toBeNull();
    app(CurrentTenant::class)->run($tenant, function () {
        $offer = Offer::sole();
        expect([$offer->name, $offer->duration_minutes, $offer->price_minor, $offer->payment_mode->value])->toBe(['Saç kesimi', 45, 35000, 'unpaid'])
            ->and($offer->staffMembers()->count())->toBe(1)
            ->and(WorkingHour::query()->orderBy('weekday')->pluck('weekday')->all())->toBe([2, 3, 4, 5, 6])
            ->and(substr(WorkingHour::query()->value('starts_at'), 0, 5))->toBe('10:00');
    });
    app(CurrentTenant::class)->clear();
    $this->get(tenantUrl('yeni-berber'))->assertOk()->assertSee('Saç kesimi');
});

it('resumes the wizard without duplicating the service', function () {
    $tenant = freshSignup();
    livewire(SetupWizard::class)->fillForm(['name' => 'Saç kesimi', 'duration_minutes' => 30, 'price_minor' => '300'])->call('saveService');

    // The page is reopened: it starts from the saved service, and saving again updates it.
    livewire(SetupWizard::class)->assertSchemaStateSet(['name' => 'Saç kesimi'])
        ->fillForm(['name' => 'Sakal tıraşı', 'duration_minutes' => 20, 'price_minor' => '150'])->call('saveService');

    expect(Offer::count())->toBe(1)->and(Offer::sole()->name)->toBe('Sakal tıraşı');
});

it('sends the owner back to the wizard until it is finished', function () {
    $tenant = freshSignup();

    $this->get(Today::getUrl(tenant: $tenant))->assertRedirect(SetupWizard::getUrl(tenant: $tenant));
    $this->get(SetupWizard::getUrl(tenant: $tenant))->assertOk();
});

it('does not stop existing tenants or staff', function () {
    [$done] = bookingFixture();
    actAsEsnafFor($done);
    $this->get(Today::getUrl(tenant: $done))->assertOk();

    $tenant = freshSignup();
    $staff = User::factory()->create();
    $staff->tenants()->attach($tenant, ['role' => 'staff']);
    $this->actingAs($staff);
    $this->get(Today::getUrl(tenant: $tenant))->assertOk();
});
