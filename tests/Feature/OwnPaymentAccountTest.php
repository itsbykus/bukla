<?php

use App\Enums\PayoutStatus;
use App\Filament\Esnaf\Pages\OwnPaymentSettings;
use App\Models\Customer;
use App\Models\LedgerEntry;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\TenantPaymentAccount;
use App\Models\TenantProfile;
use App\Models\User;
use App\Panel\Earnings;
use App\Payments\ApproveDuePayouts;
use App\Payments\Checkout\ConsentDocuments;
use App\Payments\Checkout\StartCheckout;
use App\Payments\Fake\FakeGateway;
use App\Payments\PaymentGateway;
use App\Payments\PaymentGateways;
use App\Payments\RefundOrder;
use App\Support\Money;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

use function Pest\Livewire\livewire;

beforeEach(fn () => Mail::fake());
afterEach(fn () => Carbon::setTestNow());

/** A Profesyonel tenant WITHOUT a marketplace payout profile, a ₺450 package and a customer. */
function ownFixture(): array
{
    Carbon::setTestNow('2027-01-04 06:00:00');
    [$tenant, , $service, $customer] = bookingFixture();
    $package = app(CurrentTenant::class)->run($tenant, function () use ($service) {
        $package = Offer::factory()->package()->create(['name' => '5 Seans Paketi', 'price_minor' => 45000]);
        $package->packageServices()->attach($service);

        return $package;
    });

    return [$tenant, $customer, $package];
}

function connectOwnAccount(Tenant $tenant): FakeGateway
{
    app(CurrentTenant::class)->run($tenant, fn () => TenantProfile::query()->updateOrCreate([], [
        'headline' => $tenant->name, 'address' => 'Moda Cd. 5, Kadıköy', 'whatsapp_phone' => '+905321110000',
    ]));
    $account = app(CurrentTenant::class)->run($tenant, fn () => TenantPaymentAccount::create([
        'provider' => 'iyzico', 'api_key' => 'own-api-key-1234', 'secret_key' => 'own-secret', 'verified_at' => now(),
    ]));

    return app(PaymentGateways::class)->own($account);
}

/** Opens and pays the package as the customer, the way the return URL completes it. */
function buyOwn(Tenant $tenant, Customer $customer, Offer $package, FakeGateway $gateway): Order
{
    $order = app(CurrentTenant::class)->run($tenant, fn () => app(StartCheckout::class)->forPurchase($package, $customer, 'sözleşme', '127.0.0.1')['order']);
    $gateway->settle($order->provider_token, paid: true);
    app(CurrentTenant::class)->clear();
    test()->post('/odeme/donus', ['token' => $order->provider_token]);

    return app(CurrentTenant::class)->run($tenant, fn () => $order->fresh());
}

it('saves own iyzico keys only after the provider accepts them', function () {
    [$tenant] = ownFixture();
    actAsEsnafFor($tenant)->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP'); // own keys need 2FA (Faz 8)
    app(CurrentTenant::class)->run($tenant, fn () => TenantProfile::query()->updateOrCreate([], [
        'headline' => 'x', 'address' => 'Moda Cd. 5, Kadıköy', 'whatsapp_phone' => '+905321110000',
    ]));

    app(PaymentGateways::class)->own(new TenantPaymentAccount(['provider' => 'iyzico', 'api_key' => 'wrong-key']))->failNext('verifyCredentials');
    livewire(OwnPaymentSettings::class)->fillForm(['api_key' => 'wrong-key', 'secret_key' => 'wrong-secret'])->call('save')
        ->assertHasFormErrors(['api_key']);
    expect(TenantPaymentAccount::count())->toBe(0);

    livewire(OwnPaymentSettings::class)->fillForm(['api_key' => 'own-api-key-1234', 'secret_key' => 'own-secret'])->call('save')
        ->assertHasNoFormErrors();
    $account = TenantPaymentAccount::sole();
    expect($account->api_key)->toBe('own-api-key-1234')->and($account->verified_at)->not->toBeNull()
        ->and(DB::table('tenant_payment_accounts')->value('secret_key'))->not->toContain('own-secret'); // encrypted at rest

    livewire(OwnPaymentSettings::class)->assertSee('1234')->assertDontSee('own-api-key-1234')->assertDontSee('own-secret');
});

it('keeps the page closed below Profesyonel', function () {
    [$tenant] = ownFixture();
    $tenant->changePlan('standart');
    actAsEsnafFor($tenant->fresh());

    expect(OwnPaymentSettings::canAccess())->toBeFalse();
});

it('charges through the own account with no commission', function () {
    [$tenant, $customer, $package] = ownFixture();
    $own = connectOwnAccount($tenant);

    expect(app(CurrentTenant::class)->run($tenant, fn () => $package->fresh()->isPurchasable()))->toBeTrue(); // no marketplace profile needed
    $order = buyOwn($tenant, $customer, $package, $own);

    expect([$order->status->value, $order->provider_account, $order->commission_minor, $order->to_tenant_minor, $order->payout_status])
        ->toBe(['paid', 'own', 0, 45000, PayoutStatus::Direct]);
    [$request] = $own->callsTo('startCheckout')[0];
    expect($request->subMerchantKey)->toBeNull()->and($request->subMerchantPrice)->toBeNull()
        ->and(app(PaymentGateway::class)->callsTo('startCheckout'))->toBe([]);
});

it('refunds an own-account order through the tenant\'s own account, even after a downgrade', function () {
    [$tenant, $customer, $package] = ownFixture();
    $own = connectOwnAccount($tenant);
    $order = buyOwn($tenant, $customer, $package, $own);
    $tenant->changePlan('baslangic');

    app(CurrentTenant::class)->run($tenant, fn () => app(RefundOrder::class)->handle($order->fresh(), Money::of(45000, 'TRY'), 'test', '127.0.0.1'));

    expect($own->callsTo('refundItem'))->toHaveCount(1)
        ->and(app(PaymentGateway::class)->callsTo('refundItem'))->toBe([]);
});

it('keeps own-account money out of payouts', function () {
    [$tenant, $customer, $package] = ownFixture();
    $own = connectOwnAccount($tenant);
    $order = buyOwn($tenant, $customer, $package, $own);
    Carbon::setTestNow(now()->addDays(30));

    app(ApproveDuePayouts::class)->handle();

    $earnings = app(Earnings::class);
    expect(app(CurrentTenant::class)->run($tenant, fn () => $order->fresh()->payout_status))->toBe(PayoutStatus::Direct)
        ->and(app(PaymentGateway::class)->callsTo('approveItem'))->toBe([])
        ->and($earnings->awaitingPayout($tenant))->toBe(0);
    Carbon::setTestNow('2027-01-04 07:00:00');
    expect($earnings->thisMonth($tenant))->toBe(45000)
        ->and(app(CurrentTenant::class)->run($tenant, fn () => LedgerEntry::query()->orderBy('id')->pluck('category')->all()))->toBe(['sales']);
});

it('falls back to the marketplace when the own account is removed', function () {
    [$tenant, $customer, $package] = paidFixtureWithPackage();
    connectOwnAccount($tenant);
    app(CurrentTenant::class)->run($tenant, fn () => TenantPaymentAccount::query()->update(['removed_at' => now()]));

    $order = app(CurrentTenant::class)->run($tenant, fn () => app(StartCheckout::class)->forPurchase($package, $customer, 'sözleşme', '127.0.0.1')['order']);

    expect($order->provider_account)->toBe('platform')->and($order->commission_bps)->toBe(300);
});

/** paidFixture (Profesyonel with a marketplace profile) + a package. */
function paidFixtureWithPackage(): array
{
    [$tenant, , $service, $customer] = paidFixture();
    $package = app(CurrentTenant::class)->run($tenant, fn () => Offer::factory()->package()->create(['price_minor' => 45000]));

    return [$tenant, $customer, $package];
}

it('needs the seller contact details before the own account takes payments', function () {
    [$tenant, $customer, $package] = ownFixture();
    actAsEsnafFor($tenant)->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP'); // own keys need 2FA (Faz 8)
    app(CurrentTenant::class)->run($tenant, fn () => TenantProfile::query()->delete());

    livewire(OwnPaymentSettings::class)->fillForm(['api_key' => 'own-api-key-1234', 'secret_key' => 'own-secret'])->call('save')
        ->assertHasFormErrors(['api_key' => __('own_payment.errors.seller')]);
    expect(TenantPaymentAccount::count())->toBe(0);

    // Connected while the details were there, then removed: no sales until they are back.
    connectOwnAccount($tenant);
    app(CurrentTenant::class)->run($tenant, fn () => TenantProfile::query()->update(['address' => null]));
    expect(app(CurrentTenant::class)->run($tenant, fn () => $package->fresh()->isPurchasable()))->toBeFalse();
});

it('names the seller in the contract when selling on the own account', function () {
    [$tenant, $customer, $package] = ownFixture();
    connectOwnAccount($tenant);
    $owner = User::factory()->create(['email' => 'sahip@example.test']);
    $owner->tenants()->attach($tenant, ['role' => 'owner']);

    $text = app(CurrentTenant::class)->run($tenant, fn () => app(ConsentDocuments::class)
        ->render($tenant, $package->fresh(), null, $package->fresh()->amountDueNow()));

    expect($text)->toContain('Moda Cd. 5, Kadıköy')->toContain('+905321110000')->toContain('sahip@example.test');
});

it('refunds an order through the account it was opened with', function () {
    [$tenant, $customer, $package] = ownFixture();
    $iyzico = connectOwnAccount($tenant);
    $first = buyOwn($tenant, $customer, $package, $iyzico);

    // The tenant moves to PayTR: the iyzico row is retired, a PayTR row takes new orders.
    $paytrAccount = app(CurrentTenant::class)->run($tenant, function () {
        TenantPaymentAccount::query()->update(['removed_at' => now()]);

        return TenantPaymentAccount::create(['provider' => 'paytr', 'merchant_id' => '123', 'api_key' => 'paytr-key', 'secret_key' => 'paytr-salt', 'verified_at' => now()]);
    });
    $paytr = app(PaymentGateways::class)->own($paytrAccount);
    $second = buyOwn($tenant, $customer, $package, $paytr);

    app(CurrentTenant::class)->run($tenant, fn () => app(RefundOrder::class)->handle($first->fresh(), Money::of(45000, 'TRY'), 'test'));

    expect($iyzico->callsTo('refundItem'))->toHaveCount(1)
        ->and($paytr->callsTo('refundItem'))->toBe([])
        ->and($paytr->callsTo('startCheckout'))->toHaveCount(1)
        ->and($second->payment_account_id)->toBe($paytrAccount->id)
        ->and($first->payment_account_id)->not->toBe($paytrAccount->id);
});

function paytrSettings(Tenant $tenant): void
{
    actAsEsnafFor($tenant)->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    app(CurrentTenant::class)->run($tenant, fn () => TenantProfile::query()->updateOrCreate([], [
        'headline' => 'x', 'address' => 'Moda Cd. 5, Kadıköy', 'whatsapp_phone' => '+905321110000',
    ]));
    config(['payments.driver' => 'iyzico']); // the real PayTR driver against a faked PayTR
}

it('connects a PayTR account and retires the iyzico one', function () {
    [$tenant] = ownFixture();
    connectOwnAccount($tenant);
    paytrSettings($tenant);
    Http::fake(['https://www.paytr.com/odeme/durum-sorgu' => Http::response(['status' => 'error', 'err_no' => '004', 'err_msg' => 'merchant_oid ile islem bulunamadi'])]);

    livewire(OwnPaymentSettings::class)
        ->fillForm(['provider' => 'paytr', 'merchant_id' => '123456', 'merchant_key' => 'paytr-key', 'merchant_salt' => 'paytr-salt'])
        ->call('save')->assertHasNoFormErrors();

    $active = TenantPaymentAccount::active();
    expect($active->provider)->toBe('paytr')->and($active->merchant_id)->toBe('123456')->and($active->api_key)->toBe('paytr-key')
        ->and(TenantPaymentAccount::query()->where('provider', 'iyzico')->value('removed_at'))->not->toBeNull();
    livewire(OwnPaymentSettings::class)->assertSee('PayTR')->assertDontSee('paytr-key')->assertDontSee('paytr-salt');
});

it('refuses PayTR keys the status query rejects', function () {
    [$tenant] = ownFixture();
    paytrSettings($tenant);
    Http::fake(['https://www.paytr.com/*' => Http::response(['status' => 'error', 'err_no' => '003', 'err_msg' => 'paytr_token gonderilmedi veya gecersiz'])]);

    livewire(OwnPaymentSettings::class)
        ->fillForm(['provider' => 'paytr', 'merchant_id' => '123456', 'merchant_key' => 'bad', 'merchant_salt' => 'bad'])
        ->call('save')->assertHasFormErrors(['merchant_id']);

    expect(TenantPaymentAccount::count())->toBe(0);
});

it('shows where PayTR must send its notifications', function () {
    [$tenant] = ownFixture();
    paytrSettings($tenant);

    livewire(OwnPaymentSettings::class)->fillForm(['provider' => 'paytr'])->assertSee(route('webhooks.paytr'));
});

// Final review I2: two saves at once must not leave two accounts taking orders.
it('never keeps two active own accounts', function () {
    [$tenant] = ownFixture();
    connectOwnAccount($tenant);

    // Own savepoint, as the settings page saves inside DB::transaction.
    expect(fn () => app(CurrentTenant::class)->run($tenant, fn () => DB::transaction(fn () => TenantPaymentAccount::create([
        'provider' => 'paytr', 'merchant_id' => '1', 'api_key' => 'k', 'secret_key' => 's', 'verified_at' => now(),
    ]))))->toThrow(UniqueConstraintViolationException::class, 'tenant_payment_accounts_one_active');
});
