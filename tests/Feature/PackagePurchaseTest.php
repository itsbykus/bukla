<?php

use App\Enums\OfferType;
use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Filament\Esnaf\Resources\Offers\Pages\CreateOffer;
use App\Filament\Esnaf\Resources\Offers\Pages\EditOffer;
use App\Livewire\BookingSheet;
use App\Models\CustomerPackage;
use App\Models\Offer;
use App\Models\Order;
use App\Models\PayoutProfile;
use App\Payments\ApproveDuePayouts;
use App\Payments\Checkout\CompleteCheckout;
use App\Payments\PaymentGateway;
use App\Payments\ReconcilePendingOrders;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Livewire\livewire;

afterEach(fn () => Carbon::setTestNow());

/** Buys the offer through the sheet up to the embedded payment form. */
function buyThroughSheet($tenant, Offer $offer, string $phone = '0532 123 45 67'): Testable
{
    app(CurrentTenant::class)->clear();

    return Livewire::test(BookingSheet::class, ['tenantId' => $tenant->id])
        ->call('openFor', $offer->id)->assertSet('step', 'details')
        ->set('name', 'Zeynep Kaya')->set('phone', $phone)->call('book')->passOtp()
        ->assertSet('step', 'consent')->set('consent', true)->call('pay')->assertSet('step', 'pay');
}

function packageForm(array $override = []): array
{
    return $override + [
        'type' => 'package', 'name' => '5 Seans', 'price_minor' => '1500', 'session_count' => 5, 'validity_days' => 90,
        'is_active' => true,
    ];
}

it('requires session count, validity and covered services for a package', function () {
    [$tenant, , $service] = paidFixture();
    actAsEsnafFor($tenant);

    livewire(CreateOffer::class)->fillForm(packageForm(['session_count' => null, 'validity_days' => null]))->call('create')
        ->assertHasFormErrors(['session_count', 'validity_days', 'packageServices']);
    livewire(CreateOffer::class)->fillForm(packageForm(['packageServices' => [$service->id]]))->call('create')
        ->assertHasNoFormErrors();

    $package = Offer::query()->where('type', 'package')->sole();
    expect($package->payment_mode->value)->toBe('full')
        ->and($package->duration_minutes)->toBeNull()
        ->and($package->packageServices->pluck('id')->all())->toBe([$service->id]);

    expect(fn () => DB::transaction(fn () => Offer::factory()->create(['type' => 'package', 'payment_mode' => 'full', 'duration_minutes' => null])))
        ->toThrow(QueryException::class);
});

it('offers packages only to tenants who can take payments', function () {
    [$tenant, , $service] = bookingFixture();
    actAsEsnafFor($tenant);

    livewire(CreateOffer::class)->assertSee(__('offers.help.enable_sales'))
        ->fillForm(packageForm(['packageServices' => [$service->id]]))->call('create')
        ->assertHasFormErrors(['type']);

    PayoutProfile::factory()->active()->create();
    livewire(CreateOffer::class)->fillForm(packageForm(['packageServices' => [$service->id]]))->call('create')
        ->assertHasNoFormErrors();
});

it('sells a package without an appointment and opens a balance', function () {
    [$tenant, , , , $package] = packageFixture();

    buyThroughSheet($tenant, $package);
    $order = app(CurrentTenant::class)->run($tenant, fn () => Order::sole());
    expect($order->appointment_id)->toBeNull()
        ->and($order->amount_minor)->toBe(150000)->and($order->total_minor)->toBe(150000)
        ->and($order->consent_text)->toContain('5 seans');

    app(PaymentGateway::class)->settle($order->provider_token, paid: true);
    $this->post('/odeme/donus', ['token' => $order->provider_token])->assertRedirect(tenantUrl($tenant->slug, "?odeme={$order->id}"));
    $this->get(tenantUrl($tenant->slug, "/?odeme={$order->id}"))->assertSee(__('booking.result.package_ready', ['sessions' => 5, 'date' => '4 Nisan 2027']));

    app(CurrentTenant::class)->run($tenant, function () use ($order) {
        expect($order->fresh()->status)->toBe(OrderStatus::Paid);
        $balance = CustomerPackage::sole();
        expect($balance->sessions_total)->toBe(5)->and($balance->sessions_used)->toBe(0)
            ->and($balance->remaining())->toBe(5)
            ->and($balance->expires_at->equalTo($order->fresh()->paid_at->addDays(90)))->toBeTrue()
            ->and($balance->customer->phone)->toBe('+905321234567');
    });
});

it('opens the balance only once', function () {
    [$tenant, , , , $package] = packageFixture();
    buyThroughSheet($tenant, $package);
    $order = app(CurrentTenant::class)->run($tenant, fn () => Order::sole());
    app(PaymentGateway::class)->settle($order->provider_token, paid: true);

    $this->post('/odeme/donus', ['token' => $order->provider_token]);
    $this->post('/webhooks/iyzico', ['token' => $order->provider_token]);
    app(ReconcilePendingOrders::class)->handle();
    app(CurrentTenant::class)->run($tenant, fn () => app(CompleteCheckout::class)->handle($order->fresh()));

    expect(app(CurrentTenant::class)->run($tenant, fn () => CustomerPackage::count()))->toBe(1);
});

it('marks a declined package payment failed without touching appointments', function () {
    [$tenant, , , , $package] = packageFixture();
    buyThroughSheet($tenant, $package);
    $order = app(CurrentTenant::class)->run($tenant, fn () => Order::sole());
    app(PaymentGateway::class)->settle($order->provider_token, paid: false);

    $this->post('/odeme/donus', ['token' => $order->provider_token])->assertRedirect();

    app(CurrentTenant::class)->run($tenant, function () use ($order) {
        expect($order->fresh()->status)->toBe(OrderStatus::Failed)
            ->and(CustomerPackage::count())->toBe(0);
    });
});

it('approves a purchase payout a day after payment', function () {
    [$tenant, , , , $package] = packageFixture();
    buyThroughSheet($tenant, $package);
    $order = app(CurrentTenant::class)->run($tenant, fn () => Order::sole());
    app(PaymentGateway::class)->settle($order->provider_token, paid: true);
    $this->post('/odeme/donus', ['token' => $order->provider_token]);

    expect(app(ApproveDuePayouts::class)->handle(CarbonImmutable::now()->addHours(23)))->toBe(0)
        ->and(app(ApproveDuePayouts::class)->handle(CarbonImmutable::now()->addHours(25)))->toBe(1)
        ->and(app(CurrentTenant::class)->run($tenant, fn () => $order->fresh()->payout_status))->toBe(PayoutStatus::Approved);
});

it('shows packages on the store with the buy button', function () {
    [$tenant, , , , $package] = packageFixture();

    $this->get(tenantUrl($tenant->slug, '/magaza'))->assertOk()
        ->assertSee('5 Seans Paketi')->assertSee(__('bukla.offer.cta.package'))
        ->assertSee(__('public.package_meta', ['sessions' => 5, 'days' => 90]));

    // Not sellable once payments are off: hidden from the store.
    app(CurrentTenant::class)->run($tenant, fn () => PayoutProfile::query()->update(['status' => 'rejected']));
    $this->get(tenantUrl($tenant->slug, '/magaza'))->assertDontSee('5 Seans Paketi');
    expect($package->type)->toBe(OfferType::Package);
});

// Found in the browser run: a purchase has no time, so no "change time" and no "time held" text.
it('talks about no time when buying a package', function () {
    [$tenant, , , , $package] = packageFixture();
    app(CurrentTenant::class)->clear();

    $sheet = Livewire::test(BookingSheet::class, ['tenantId' => $tenant->id])
        ->call('openFor', $package->id)
        ->set('name', 'Zeynep Kaya')->set('phone', '0532 123 45 67')->call('book')->passOtp()
        ->assertSet('step', 'consent')->assertDontSee(__('booking.back'));

    $sheet->set('consent', true)->call('pay')->assertSet('step', 'pay')
        ->assertDontSee(__('booking.paying', ['minutes' => 10]))->assertSee(__('booking.paying_purchase'))
        ->call('cancelPayment')->assertSet('step', 'details');
});

// Final review: a sold package keeps its orders and balances, so it cannot be deleted (no 500).
it('keeps a sold package from being deleted', function () {
    $fx = packageFixture();
    ownedPackage($fx);
    actAsEsnafFor($fx[0]);

    livewire(EditOffer::class, ['record' => $fx[4]->getRouteKey()])
        ->assertActionHidden('delete');
});
