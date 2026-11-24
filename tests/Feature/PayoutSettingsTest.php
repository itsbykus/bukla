<?php

use App\Enums\PayoutProfileStatus;
use App\Enums\SubMerchantType;
use App\Filament\Admin\Resources\PayoutProfiles\Pages\ListPayoutProfiles;
use App\Filament\Esnaf\Pages\PayoutSettings;
use App\Models\PayoutProfile;
use App\Models\User;
use App\Payments\PaymentGateway;
use App\Support\TurkishIds;
use App\Tenancy\CurrentTenant;
use App\Tenancy\Rls;
use Filament\Facades\Filament;

use function Pest\Livewire\livewire;

function payoutForm(array $override = []): array
{
    return $override + [
        'type' => 'personal', 'contact_name' => 'Ayşe', 'contact_surname' => 'Yılmaz', 'email' => 'ayse@example.com',
        'gsm_number' => '0532 123 45 67', 'address' => 'Moda Cad. 1, Kadıköy, İstanbul',
        'identity_number' => '10000000146', 'iban' => 'TR33 0006 1005 1978 6457 8413 26',
        'tax_office' => null, 'tax_number' => null, 'legal_company_title' => null,
    ];
}

beforeEach(function () {
    [$this->tenant] = bookingFixture();
    $this->owner = actAsEsnafFor($this->tenant);
    $this->owner->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP'); // payout details need 2FA (Faz 8)
});

it('registers a personal payout profile and enables payments', function () {
    livewire(PayoutSettings::class)->fillForm(payoutForm())->call('save')->assertHasNoFormErrors();

    [$merchant] = app(PaymentGateway::class)->callsTo('registerSubMerchant')[0];
    expect($merchant->type)->toBe(SubMerchantType::Personal)
        ->and($merchant->externalId)->toBe($this->tenant->id)
        ->and($merchant->gsmNumber)->toBe('+905321234567')
        ->and($merchant->iban)->toBe('TR330006100519786457841326')
        ->and($merchant->identityNumber)->toBe('10000000146');

    $profile = PayoutProfile::sole();
    expect($profile->status)->toBe(PayoutProfileStatus::Active)
        ->and($profile->provider_key)->toBe('sm-'.$this->tenant->id)
        ->and($this->tenant->fresh()->canAcceptPayments())->toBeTrue();

    livewire(PayoutSettings::class)->assertSee(__('payouts.status.active'));
});

it('shows the provider rejection reason and keeps payments off', function () {
    app(PaymentGateway::class)->failNext('registerSubMerchant', 'SM01');

    livewire(PayoutSettings::class)->fillForm(payoutForm())->call('save')
        ->assertSee(__('payouts.status.rejected', ['reason' => 'Fake provider refused registerSubMerchant']));

    expect(PayoutProfile::sole()->status)->toBe(PayoutProfileStatus::Rejected)
        ->and($this->tenant->fresh()->canAcceptPayments())->toBeFalse();
});

it('updates an active profile without changing its type', function () {
    livewire(PayoutSettings::class)->fillForm(payoutForm())->call('save');

    livewire(PayoutSettings::class)
        ->assertFormFieldDisabled('type')
        ->fillForm(payoutForm(['address' => 'Yeni adres 2']))->call('save')->assertHasNoFormErrors();

    $gateway = app(PaymentGateway::class);
    expect($gateway->callsTo('registerSubMerchant'))->toHaveCount(1)
        ->and($gateway->callsTo('updateSubMerchant'))->toHaveCount(1)
        ->and($gateway->callsTo('updateSubMerchant')[0][1])->toBe('sm-'.$this->tenant->id)
        ->and(PayoutProfile::sole()->address)->toBe('Yeni adres 2');
});

it('asks companies for their tax details', function () {
    livewire(PayoutSettings::class)->fillForm(payoutForm(['type' => 'limited_company']))->call('save')
        ->assertHasFormErrors(['tax_office', 'tax_number', 'legal_company_title']);

    livewire(PayoutSettings::class)
        ->fillForm(payoutForm(['type' => 'limited_company', 'tax_office' => 'Kadıköy', 'tax_number' => '1234567890', 'legal_company_title' => 'Yılmaz Ltd. Şti.']))
        ->call('save')->assertHasNoFormErrors();

    expect(PayoutProfile::sole()->tax_number)->toBe('1234567890');
});

it('validates TCKN, VKN and IBAN checksums in the form', function (array $override, string $field) {
    livewire(PayoutSettings::class)->fillForm(payoutForm($override))->call('save')->assertHasFormErrors([$field]);
})->with([
    'bad tckn' => [['identity_number' => '12345678901'], 'identity_number'],
    'bad iban' => [['iban' => 'TR330006100519786457841327'], 'iban'],
    'foreign iban' => [['iban' => 'DE89370400440532013000'], 'iban'],
    'bad vkn' => [['type' => 'private_company', 'tax_office' => 'Kadıköy', 'legal_company_title' => 'Ayşe Kuaför', 'tax_number' => '1234567891'], 'tax_number'],
]);

it('knows valid Turkish identity, tax and IBAN numbers', function () {
    expect(TurkishIds::isValidTckn('10000000146'))->toBeTrue()
        ->and(TurkishIds::isValidTckn('12345678901'))->toBeFalse()
        ->and(TurkishIds::isValidTckn('00000000146'))->toBeFalse()
        ->and(TurkishIds::isValidVkn('1234567890'))->toBeTrue()
        ->and(TurkishIds::isValidVkn('1234567891'))->toBeFalse()
        ->and(TurkishIds::isValidIban('TR330006100519786457841326'))->toBeTrue()
        ->and(TurkishIds::isValidIban('TR330006100519786457841327'))->toBeFalse();
});

it('hides payout settings from staff members', function () {
    $staff = User::factory()->create();
    $staff->tenants()->attach($this->tenant, ['role' => 'staff']);
    $this->actingAs($staff);

    expect(PayoutSettings::canAccess())->toBeFalse();
    $this->actingAs($this->owner);
    expect(PayoutSettings::canAccess())->toBeTrue();
});

it('lists payout profiles for the superadmin without identity numbers', function () {
    PayoutProfile::factory()->create();
    app(CurrentTenant::class)->clear();
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['is_superadmin' => true]), 'admin');
    Rls::setBypass(true); // what the admin panel's BypassRls middleware does (livewire tests skip middleware)

    $profiles = PayoutProfile::withoutGlobalScopes()->get();
    expect($profiles)->toHaveCount(1);

    livewire(ListPayoutProfiles::class)
        ->assertCanSeeTableRecords($profiles)
        ->assertSee($this->tenant->name)
        ->assertDontSee('10000000146')
        ->assertDontSee('TR330006100519786457841326');
});
