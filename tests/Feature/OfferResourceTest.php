<?php

use App\Enums\OfferType;
use App\Enums\PaymentMode;
use App\Filament\Esnaf\Resources\Offers\Pages\CreateOffer;
use App\Filament\Esnaf\Resources\Offers\Pages\EditOffer;
use App\Models\Offer;
use App\Models\StaffMember;
use Illuminate\Support\Facades\DB;

use function Pest\Livewire\livewire;

function serviceForm(array $override = []): array
{
    return $override + [
        'name' => 'Saç Kesimi', 'price_minor' => '350', 'duration_minutes' => 30, 'buffer_minutes' => 0,
        'location_mode' => 'in_person', 'is_active' => true,
    ];
}

it('creates an unpaid service with the price in kuruş and the tenant currency', function () {
    $tenant = actAsEsnaf();

    livewire(CreateOffer::class)->fillForm(serviceForm())->call('create')->assertHasNoFormErrors();

    $offer = Offer::sole();
    expect($offer->only(['price_minor', 'currency', 'tenant_id']))->toBe(['price_minor' => 35000, 'currency' => 'TRY', 'tenant_id' => $tenant->id])
        ->and($offer->type)->toBe(OfferType::Service)
        ->and($offer->payment_mode)->toBe(PaymentMode::Unpaid);
});

it('links staff through the tenant-owned pivot', function () {
    $tenant = actAsEsnaf();
    $staff = StaffMember::factory()->create();

    livewire(CreateOffer::class)->fillForm(serviceForm(['staffMembers' => [$staff->id]]))->call('create')->assertHasNoFormErrors();

    expect(DB::table('offer_staff_member')->where('staff_member_id', $staff->id)->value('tenant_id'))->toBe($tenant->id);
});

it('shows a stored price back in TL', function () {
    actAsEsnaf();
    $offer = Offer::factory()->create(['price_minor' => 45050]);

    livewire(EditOffer::class, ['record' => $offer->getRouteKey()])->assertSchemaStateSet(['price_minor' => '450,50']);
});

it('validates duration and price', function (array $override, string $field) {
    actAsEsnaf();

    livewire(CreateOffer::class)->fillForm(serviceForm($override))->call('create')->assertHasFormErrors([$field]);
})->with([
    'no duration' => [['duration_minutes' => null], 'duration_minutes'],
    'too short' => [['duration_minutes' => 4], 'duration_minutes'],
    'too long' => [['duration_minutes' => 601], 'duration_minutes'],
    'bad price' => [['price_minor' => '3,5,0'], 'price_minor'],
]);

it('does not offer paid modes in this phase', function () {
    actAsEsnaf();

    livewire(CreateOffer::class)->assertFormFieldDoesNotExist('payment_mode');
});
