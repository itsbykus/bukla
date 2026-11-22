<?php

use App\Enums\PaymentMode;
use App\Filament\Esnaf\Resources\Offers\Pages\CreateOffer;
use App\Filament\Esnaf\Resources\Offers\Pages\EditOffer;
use App\Models\Offer;
use App\Models\PayoutProfile;

use function Pest\Livewire\livewire;

beforeEach(function () {
    [$this->tenant] = bookingFixture();
    actAsEsnafFor($this->tenant);
});

function paidServiceForm(array $override = []): array
{
    return $override + [
        'name' => 'Saç Kesimi', 'price_minor' => '450', 'duration_minutes' => 30, 'buffer_minutes' => 0,
        'location_mode' => 'in_person', 'is_active' => true,
    ];
}

it('offers paid modes only once payments are enabled', function () {
    livewire(CreateOffer::class)
        ->assertFormFieldExists('payment_mode')
        ->assertSee(__('offers.help.enable_payments'))
        ->fillForm(paidServiceForm(['payment_mode' => 'full']))->call('create')
        ->assertHasFormErrors(['payment_mode']);

    PayoutProfile::factory()->active()->create();

    livewire(CreateOffer::class)
        ->assertDontSee(__('offers.help.enable_payments'))
        ->fillForm(paidServiceForm(['name' => 'Tam ödemeli', 'payment_mode' => 'full']))->call('create')
        ->assertHasNoFormErrors();

    expect(Offer::where('name', 'Tam ödemeli')->sole()->payment_mode)->toBe(PaymentMode::Full);
});

it('stores a fixed or percentage deposit', function () {
    PayoutProfile::factory()->active()->create();

    livewire(CreateOffer::class)
        ->fillForm(paidServiceForm(['name' => 'Sabit', 'payment_mode' => 'deposit', 'deposit_type' => 'amount', 'deposit_minor' => '150']))
        ->call('create')->assertHasNoFormErrors();
    livewire(CreateOffer::class)
        ->fillForm(paidServiceForm(['name' => 'Yüzde', 'payment_mode' => 'deposit', 'deposit_type' => 'percent', 'deposit_bps' => '20']))
        ->call('create')->assertHasNoFormErrors();

    $fixed = Offer::where('name', 'Sabit')->sole();
    $percent = Offer::where('name', 'Yüzde')->sole();
    expect([$fixed->deposit_minor, $fixed->deposit_bps])->toBe([15000, null])
        ->and([$percent->deposit_minor, $percent->deposit_bps])->toBe([null, 2000])
        ->and($percent->amountDueNow()->amount)->toBe(9000);

    // Switching rule or mode clears the other value, so the DB check never sees both.
    livewire(EditOffer::class, ['record' => $percent->getRouteKey()])
        ->assertSchemaStateSet(['deposit_type' => 'percent', 'deposit_bps' => '20'])
        ->fillForm(['payment_mode' => 'unpaid'])->call('save')->assertHasNoFormErrors();
    expect($percent->fresh()->only(['deposit_minor', 'deposit_bps']))->toBe(['deposit_minor' => null, 'deposit_bps' => null]);
});

it('refuses a deposit below ₺1 or not below the price', function (array $override, string $field) {
    PayoutProfile::factory()->active()->create();

    livewire(CreateOffer::class)->fillForm(paidServiceForm(['payment_mode' => 'deposit'] + $override))->call('create')
        ->assertHasFormErrors([$field]);
})->with([
    'below ₺1' => [['deposit_type' => 'amount', 'deposit_minor' => '0,50'], 'deposit_minor'],
    'equal to price' => [['deposit_type' => 'amount', 'deposit_minor' => '450'], 'deposit_minor'],
    'zero percent' => [['deposit_type' => 'percent', 'deposit_bps' => '0'], 'deposit_bps'],
    'hundred percent' => [['deposit_type' => 'percent', 'deposit_bps' => '100'], 'deposit_bps'],
    'missing' => [['deposit_type' => 'amount', 'deposit_minor' => null], 'deposit_minor'],
]);

it('refuses a full payment below ₺1', function () {
    PayoutProfile::factory()->active()->create();

    livewire(CreateOffer::class)->fillForm(paidServiceForm(['payment_mode' => 'full', 'price_minor' => '0,50']))->call('create')
        ->assertHasFormErrors(['price_minor']);
});

// Review M3 (re-graded): a percentage deposit must still be at least ₺1.
it('refuses a percentage deposit that comes out below ₺1', function () {
    PayoutProfile::factory()->active()->create();

    livewire(CreateOffer::class)
        ->fillForm(paidServiceForm(['price_minor' => '50', 'payment_mode' => 'deposit', 'deposit_type' => 'percent', 'deposit_bps' => '1']))
        ->call('create')->assertHasFormErrors(['deposit_bps']);
});
