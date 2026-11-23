<?php

use App\Enums\TenantStatus;
use App\Filament\Esnaf\Resources\Offers\Pages\CreateOffer;
use App\Models\PayoutProfile;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;

use function Pest\Livewire\livewire;

it('does not let mass assignment change the plan or the status', function () {
    $tenant = Tenant::factory()->create(['plan_code' => 'baslangic']);

    $tenant->update(['plan_code' => 'profesyonel', 'status' => 'suspended', 'name' => 'Yeni Ad']);
    $tenant->refresh();
    expect($tenant->plan_code)->toBe('baslangic')->and($tenant->status)->toBe(TenantStatus::Active)->and($tenant->name)->toBe('Yeni Ad');

    $tenant->changePlan('profesyonel');
    $tenant->changeStatus(TenantStatus::Suspended);
    $tenant->refresh();
    expect($tenant->plan_code)->toBe('profesyonel')->and($tenant->status)->toBe(TenantStatus::Suspended);
});

it('builds panel utilities from the panel views', function () {
    $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
    $css = file_get_contents(public_path('build/'.$manifest['resources/css/bukla-panel.css']['file']));

    // Tailwind only emits classes our panel views use (whatsapp-connect uses mt-2 and text-sm).
    expect($css)->toContain('.mt-2{')->toContain('.text-sm{');
});

it('names the name field by offer type', function () {
    [$tenant] = bookingFixture();
    actAsEsnafFor($tenant);
    app(CurrentTenant::class)->run($tenant, fn () => PayoutProfile::factory()->active()->create());

    livewire(CreateOffer::class)->assertSee(__('offers.fields.name'))
        ->fillForm(['type' => 'package'])->assertSee(__('offers.fields.name_package'))
        ->fillForm(['type' => 'digital'])->assertSee(__('offers.fields.name_digital'));
});
