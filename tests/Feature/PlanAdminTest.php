<?php

use App\Filament\Admin\Resources\Plans\Pages\EditPlan;
use App\Filament\Admin\Resources\Plans\Pages\ListPlans;
use App\Models\Plan;
use App\Models\User;
use Database\Seeders\PlanSeeder;
use Filament\Facades\Filament;

use function Pest\Livewire\livewire;

// livewire() component tests skip the panel middleware, so MFA does not interfere here.
beforeEach(function () {
    $this->seed(PlanSeeder::class);
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['is_superadmin' => true]), 'admin');
});

it('lists the three plans', function () {
    livewire(ListPlans::class)->assertCanSeeTableRecords(Plan::all());
});

it('lets a superadmin change a price in TL and stores kuruş', function () {
    livewire(EditPlan::class, ['record' => 'standart'])
        ->fillForm(['monthly_price' => '349,00', 'commission_percent' => '4,5'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Plan::find('standart')->only(['monthly_price_minor', 'commission_bps']))
        ->toBe(['monthly_price_minor' => 34900, 'commission_bps' => 450]);
});

it('shows stored kuruş as TL in the form', function () {
    livewire(EditPlan::class, ['record' => 'profesyonel'])
        ->assertSchemaStateSet(['monthly_price' => '799,00', 'commission_percent' => '3']);
});

it('rejects a negative price', function () {
    livewire(EditPlan::class, ['record' => 'standart'])
        ->fillForm(['monthly_price' => '-1'])
        ->call('save')
        ->assertHasFormErrors(['monthly_price']);
});
