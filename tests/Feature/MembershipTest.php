<?php

use App\Booking\BookAppointment;
use App\Booking\CustomerData;
use App\Customers\Otp\OtpSender;
use App\Enums\LocationMode;
use App\Enums\OrderStatus;
use App\Filament\Esnaf\Pages\Earnings as EarningsPage;
use App\Filament\Esnaf\Resources\Offers\Pages\CreateOffer;
use App\Livewire\BookingSheet;
use App\Livewire\MyBookings;
use App\Models\Customer;
use App\Models\CustomerPackage;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Tenant;
use App\Payments\Checkout\ConsentDocuments;
use App\Payments\Checkout\FulfilPurchase;
use App\Payments\PaymentGateway;
use App\Support\Money;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

use function Pest\Livewire\livewire;

beforeEach(fn () => Mail::fake());
afterEach(fn () => Carbon::setTestNow());

/** paidFixture (Profesyonel, Monday 2027-01-04 09.00 Istanbul) + "Aylık sınırsız kesim" covering the fixture's service. */
function membershipFixture(?int $sessions = null): array
{
    [$tenant, $staff, $service, $customer] = paidFixture();
    $membership = app(CurrentTenant::class)->run($tenant, function () use ($service, $sessions) {
        $membership = Offer::factory()->create([
            'type' => 'membership', 'name' => 'Aylık sınırsız kesim', 'price_minor' => 150000, 'payment_mode' => 'full',
            'session_count' => $sessions, 'duration_minutes' => null, 'location_mode' => null,
        ]);
        $membership->packageServices()->attach($service);

        return $membership;
    });

    return [$tenant, $staff, $service, $customer, $membership];
}

/** A paid membership order for the customer at the given moment, fulfilled like CompleteCheckout does. */
function payMembership(Tenant $tenant, Offer $membership, Customer $customer, string $paidAtUtc): CustomerPackage
{
    return app(CurrentTenant::class)->run($tenant, function () use ($membership, $customer, $paidAtUtc) {
        $order = Order::factory()->create([
            'offer_id' => $membership->id, 'customer_id' => $customer->id, 'amount_minor' => 150000, 'total_minor' => 150000,
            'commission_bps' => 300, 'commission_minor' => 4500, 'to_tenant_minor' => 145500,
            'status' => 'paid', 'paid_at' => $paidAtUtc,
        ]);
        app(FulfilPurchase::class)->handle($order);

        return CustomerPackage::query()->where('order_id', $order->id)->sole();
    });
}

function bookWith(Tenant $tenant, Offer $service, string $utc, ?CustomerPackage $package)
{
    return app(CurrentTenant::class)->run($tenant, fn () => app(BookAppointment::class)->handle(
        $service->fresh(), null, CarbonImmutable::parse($utc), new CustomerData('Zeynep Kaya', $package?->customer->phone ?? '+905321234567', verified: true),
        LocationMode::InPerson, package: $package,
    ));
}

function usable(Tenant $tenant, Offer $service, string $utc): ?CustomerPackage
{
    return app(CurrentTenant::class)->run($tenant, fn () => CustomerPackage::query()->usableFor($service, CarbonImmutable::parse($utc))->first());
}

it('sells a membership and books covered services from it', function () {
    [$tenant, , $service, , $membership] = membershipFixture();
    app(CurrentTenant::class)->clear();
    $this->get(tenantUrl($tenant->slug, '/magaza'))->assertOk()->assertSee('Aylık sınırsız kesim')->assertSee(__('bukla.offer.cta.membership'));

    // Bought through the sheet like any package.
    Livewire::test(BookingSheet::class, ['tenantId' => $tenant->id])
        ->call('openFor', $membership->id)->assertSet('step', 'details')
        ->set('name', 'Zeynep Kaya')->set('phone', '0532 123 45 67')->call('book')->passOtp()
        ->set('consent', true)->call('pay')->assertSet('step', 'pay');
    $order = app(CurrentTenant::class)->run($tenant, fn () => Order::sole());
    app(PaymentGateway::class)->settle($order->provider_token, paid: true);
    $this->post('/odeme/donus', ['token' => $order->provider_token]);

    $period = app(CurrentTenant::class)->run($tenant, fn () => CustomerPackage::sole());
    expect($period->sessions_total)->toBeNull()
        ->and($period->starts_at->toDateTimeString())->toBe('2027-01-04 06:00:00')
        ->and($period->expires_at->toDateTimeString())->toBe('2027-02-04 06:00:00')
        ->and($period->isMembership())->toBeTrue();

    $appointment = bookWith($tenant, $service, '2027-01-05 08:00:00', usable($tenant, $service, '2027-01-05 08:00:00'));
    expect($appointment->customer_package_id)->toBe($period->id)
        ->and($appointment->status->value)->toBe('confirmed');

    // A service the membership does not cover cannot use it.
    $other = app(CurrentTenant::class)->run($tenant, fn () => Offer::factory()->create(['duration_minutes' => 30]));
    expect(usable($tenant, $other, '2027-01-05 10:00:00'))->toBeNull();
});

it('chains renewal periods without overlap', function () {
    [$tenant, , , $customer, $membership] = membershipFixture();

    $first = payMembership($tenant, $membership, $customer, '2027-01-10 09:00:00');
    $second = payMembership($tenant, $membership, $customer, '2027-02-05 09:00:00');
    $third = payMembership($tenant, $membership, $customer, '2027-02-05 09:05:00'); // paid twice
    $late = payMembership($tenant, $membership, $customer, '2027-04-20 09:00:00'); // after the last ended

    $periods = collect([$first, $second, $third, $late])
        ->map(fn (CustomerPackage $p) => [$p->starts_at->toDateString(), $p->expires_at->toDateString()])->all();
    expect($periods)->toBe([
        ['2027-01-10', '2027-02-10'],
        ['2027-02-10', '2027-03-10'],
        ['2027-03-10', '2027-04-10'],
        ['2027-04-20', '2027-05-20'],
    ]);
});

it('does not use a period before it starts', function () {
    [$tenant, , $service, $customer, $membership] = membershipFixture();
    $first = payMembership($tenant, $membership, $customer, '2027-01-04 06:00:00');
    $next = payMembership($tenant, $membership, $customer, '2027-01-20 06:00:00');

    expect(usable($tenant, $service, '2027-01-05 08:00:00')?->id)->toBe($first->id)
        ->and(usable($tenant, $service, '2027-02-08 08:00:00')?->id)->toBe($next->id);
});

it('counts sessions per period when the membership is limited', function () {
    [$tenant, , $service, $customer, $membership] = membershipFixture(sessions: 4);
    $period = payMembership($tenant, $membership, $customer, '2027-01-04 06:00:00');

    foreach (['2027-01-05', '2027-01-06', '2027-01-07', '2027-01-08'] as $day) {
        bookWith($tenant, $service, "{$day} 08:00:00", usable($tenant, $service, "{$day} 08:00:00"));
    }

    expect(app(CurrentTenant::class)->run($tenant, fn () => $period->fresh()->remaining()))->toBe(0)
        ->and(usable($tenant, $service, '2027-01-09 08:00:00'))->toBeNull();
});

it('refuses a membership offer on Başlangıç', function () {
    [$tenant, , , , $membership] = membershipFixture();
    $tenant->changePlan('baslangic');
    actAsEsnafFor($tenant->fresh());

    expect($membership->fresh()->isPurchasable())->toBeFalse();
    livewire(CreateOffer::class)->fillForm(['type' => 'membership', 'name' => 'Üyelik', 'price_minor' => '1500'])
        ->call('create')->assertHasFormErrors(['type']);
    app(CurrentTenant::class)->clear();
    $this->get(tenantUrl($tenant->slug, '/magaza'))->assertDontSee('Aylık sınırsız kesim');
});

it('lets the esnaf create a membership on Standart', function () {
    [$tenant, , $service] = membershipFixture();
    $tenant->changePlan('standart');
    actAsEsnafFor($tenant->fresh());

    livewire(CreateOffer::class)->fillForm([
        'type' => 'membership', 'name' => 'Haftalık kontrol', 'price_minor' => '1200', 'session_count' => 4,
        'packageServices' => [$service->id], 'is_active' => true,
    ])->call('create')->assertHasNoFormErrors();

    $offer = Offer::query()->where('name', 'Haftalık kontrol')->sole();
    expect([$offer->type->value, $offer->session_count, $offer->validity_days, $offer->payment_mode->value])->toBe(['membership', 4, null, 'full'])
        ->and($offer->packageServices()->pluck('offers.id')->all())->toBe([$service->id]);
});

it('lists active memberships on Randevularım', function () {
    [$tenant, , , $customer, $membership] = membershipFixture();
    payMembership($tenant, $membership, $customer, '2027-01-04 06:00:00');
    app(CurrentTenant::class)->clear();

    app(CurrentTenant::class)->run($tenant, fn () => $customer->update(['phone' => '+905321234567']));

    app(CurrentTenant::class)->clear();
    Livewire::test(MyBookings::class, ['tenantId' => $tenant->id])
        ->set('phone', '0532 123 45 67')->call('requestCode')
        ->set('code', app(OtpSender::class)->lastCodeFor('+905321234567'))->call('verify')->assertSet('step', 'list')
        ->assertSee(__('my_bookings.memberships'))
        ->assertSee('Aylık sınırsız kesim')
        ->assertSee(__('my_bookings.unlimited'))
        ->assertSee('4 Şubat 2027');
});

it('describes membership renewal and package scope in the agreement', function () {
    [$tenant, , $service, , $membership] = membershipFixture();
    $documents = app(ConsentDocuments::class);

    $text = app(CurrentTenant::class)->run($tenant, fn () => $documents->render($tenant, $membership, null, Money::of(150000, 'TRY')));
    expect($text)->toContain('Üyelik bir takvim ayı geçerlidir ve kendiliğinden yenilenmez.')
        ->toContain('yenileme linki')
        ->toContain('Henüz başlamamış')
        ->not->toContain('Randevu, ödeme onaylanınca kesinleşir.');

    $package = app(CurrentTenant::class)->run($tenant, fn () => Offer::factory()->package()->create(['session_count' => 5, 'validity_days' => 90]));
    $text = app(CurrentTenant::class)->run($tenant, fn () => $documents->render($tenant, $package, null, Money::of(150000, 'TRY')));
    expect($text)->toContain('5 seans')->toContain('90 gün');
});

it('refunds a membership period that has not started', function () {
    [$tenant, , $service, $customer, $membership] = membershipFixture();
    $current = payMembership($tenant, $membership, $customer, '2027-01-04 06:00:00');
    $next = payMembership($tenant, $membership, $customer, '2027-01-05 06:00:00'); // starts when the current one ends
    actAsEsnafFor($tenant);
    $order = fn (CustomerPackage $p) => app(CurrentTenant::class)->run($tenant, fn () => Order::query()->findOrFail($p->order_id));
    app(CurrentTenant::class)->run($tenant, fn () => $order($next)->forceFill(['provider_transaction_id' => 'trx-next'])->save());

    livewire(EarningsPage::class)->assertTableActionHidden('refund', $order($current))
        ->callTableAction('refund', $order($next))->assertHasNoTableActionErrors();

    expect($order($next)->fresh()->status)->toBe(OrderStatus::Refunded)
        ->and(usable($tenant, $service, '2027-02-10 08:00:00'))->toBeNull()
        ->and(usable($tenant, $service, '2027-01-20 08:00:00')?->id)->toBe($current->id);
});
