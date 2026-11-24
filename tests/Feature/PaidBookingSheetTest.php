<?php

use App\Enums\AppointmentStatus;
use App\Enums\OrderStatus;
use App\Legal\LegalDocuments;
use App\Livewire\BookingSheet;
use App\Models\Appointment;
use App\Models\Offer;
use App\Models\Order;
use App\Models\TenantProfile;
use App\Payments\Checkout\ConsentDocuments;
use App\Payments\PaymentGateway;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

afterEach(fn () => Carbon::setTestNow());

/** Opens the sheet for the offer, picks 10.00 on Monday and fills name + phone. */
function paidSheet($tenant, $offer): Testable
{
    app(CurrentTenant::class)->clear();

    return Livewire::test(BookingSheet::class, ['tenantId' => $tenant->id])
        ->call('openFor', $offer->id)->set('time', '10:00')->call('next')
        ->set('name', 'Zeynep Kaya')->set('phone', '0532 123 45 67')->call('book')->passOtp();
}

function inTenant($tenant, Closure $callback): mixed
{
    return app(CurrentTenant::class)->run($tenant, $callback);
}

it('asks for consent before opening the payment form', function () {
    [$tenant, , $offer] = paidFixture(['name' => 'Ayşe Kuaför']);

    $sheet = paidSheet($tenant, $offer)->assertSet('step', 'consent')
        ->assertSee(__('booking.consent.accept'))
        ->assertSee('Ayşe Kuaför')
        ->assertSee(__('booking.pay', ['amount' => '₺450']));

    $sheet->call('pay')->assertSet('step', 'consent')->assertSee(__('booking.errors.consent'));
    expect(inTenant($tenant, fn () => Appointment::count()))->toBe(0);
});

it('creates a pending order with the commission and a copy of the agreement', function () {
    [$tenant, , $offer] = paidFixture(['name' => 'Ayşe Kuaför', 'plan_code' => 'baslangic']);

    paidSheet($tenant, $offer)->set('consent', true)->call('pay')->assertSet('step', 'pay');

    inTenant($tenant, function () use ($offer) {
        $order = Order::sole();
        expect($order->status)->toBe(OrderStatus::Pending)
            ->and($order->amount_minor)->toBe(45000)
            ->and($order->total_minor)->toBe(45000)
            ->and($order->commission_bps)->toBe(800)
            ->and($order->commission_minor)->toBe(3600)
            ->and($order->to_tenant_minor)->toBe(41400)
            ->and($order->provider_token)->toStartWith('fake-')
            ->and($order->consent_version)->toBe(app(ConsentDocuments::class)->version())
            ->and($order->consent_version)->toBe(LegalDocuments::version('mesafeli-satis').'+'.LegalDocuments::version('on-bilgilendirme'))
            ->and($order->consent_text)->toContain('Ayşe Kuaför')->toContain('₺450')->toContain($offer->name)
            ->and($order->consent_ip)->toBe('127.0.0.1')
            ->and($order->appointment->status)->toBe(AppointmentStatus::PendingPayment);
    });

    [$request] = app(PaymentGateway::class)->callsTo('startCheckout')[0];
    expect($request->subMerchantPrice->amount)->toBe(41400)
        ->and($request->amount->amount)->toBe(45000)
        ->and($request->buyer->name)->toBe('Zeynep')
        ->and($request->buyer->surname)->toBe('Kaya')
        ->and($request->buyer->email)->toBe('noreply@'.config('bukla.app_domain'))
        ->and($request->callbackUrl)->toBe(route('payment.return'));
});

it('charges only the deposit and states the remainder', function () {
    [$tenant, , $offer] = paidFixture();
    inTenant($tenant, fn () => $offer->update(['payment_mode' => 'deposit', 'deposit_minor' => 15000]));

    paidSheet($tenant, $offer)
        ->assertSee(__('booking.pay_deposit', ['amount' => '₺150']))
        ->set('consent', true)->call('pay')->assertSet('step', 'pay');

    inTenant($tenant, function () {
        $order = Order::sole();
        expect($order->amount_minor)->toBe(15000)
            ->and($order->total_minor)->toBe(45000)
            ->and($order->consent_text)->toContain('₺300');
    });
});

it('embeds the payment form in the sheet', function () {
    [$tenant, , $offer] = paidFixture();

    paidSheet($tenant, $offer)->set('consent', true)->call('pay')
        ->assertSee('iyzipay-checkout-form', false)
        ->assertSee('data-checkout-form', false);
});

it('releases the hold when the customer gives up', function () {
    [$tenant, , $offer] = paidFixture();

    paidSheet($tenant, $offer)->set('consent', true)->call('pay')->call('cancelPayment')->assertSet('step', 'pick');

    inTenant($tenant, function () {
        expect(Appointment::sole()->status)->toBe(AppointmentStatus::Cancelled)
            ->and(Order::sole()->status)->toBe(OrderStatus::Expired);
    });
});

it('releases the hold and shows an error when the provider is down', function () {
    [$tenant, , $offer] = paidFixture();
    app(PaymentGateway::class)->failNext('startCheckout', 'down', retryable: true);

    paidSheet($tenant, $offer)->set('consent', true)->call('pay')
        ->assertSee(__('booking.errors.payment_unavailable'))
        ->assertSet('step', 'consent');

    inTenant($tenant, function () {
        expect(Appointment::sole()->status)->toBe(AppointmentStatus::Cancelled)
            ->and(Order::sole()->status)->toBe(OrderStatus::Failed);
    });
});

it('uses the tenant address and the customer e-mail for the buyer when known', function () {
    [$tenant, , $offer, $customer] = paidFixture();
    inTenant($tenant, function () use ($customer) {
        TenantProfile::create(['headline' => 'Salon', 'address' => 'Moda Cad. 5']);
        $customer->update(['phone' => '+905321234567', 'email' => 'zeynep@example.com']);
    });

    paidSheet($tenant, $offer)->set('consent', true)->call('pay');

    [$request] = app(PaymentGateway::class)->callsTo('startCheckout')[0];
    expect($request->buyer->email)->toBe('zeynep@example.com')->and($request->buyer->address)->toBe('Moda Cad. 5');
});

it('names the seller with the contact person in full', function () {
    [$tenant, , $offer] = paidFixture(['name' => 'Ayşe Kuaför']);

    paidSheet($tenant, $offer)->set('consent', true)->call('pay');

    inTenant($tenant, fn () => expect(Order::sole()->consent_text)->toContain('Hizmet veren: Ayşe Kuaför (Ayşe Yılmaz)'));
});

it('decodes the embedded form as UTF-8 in the browser', function () {
    $html = view('payments.embedded-form', ['html' => '<p>Ödemeyi tamamla ₺150</p>'])->render();

    // atob() alone yields Latin-1 bytes ("Ã–demeyi"): the bytes must go through TextDecoder.
    expect($html)->toContain('new TextDecoder()')
        ->and($html)->toContain('data-html="'.base64_encode('<p>Ödemeyi tamamla ₺150</p>').'"');
});

// Review I2
it('refuses pay() outside the consent step', function () {
    [$tenant, , $offer] = paidFixture();
    app(CurrentTenant::class)->clear();

    Livewire::test(BookingSheet::class, ['tenantId' => $tenant->id])
        ->call('openFor', $offer->id)->set('time', '10:00')
        ->set('name', 'Zeynep Kaya')->set('phone', '0532 123 45 67')->set('consent', true)
        ->call('pay');

    expect(inTenant($tenant, fn () => Appointment::count()))->toBe(0);
});

it('counts paying attempts against the booking limits', function () {
    [$tenant, , $offer] = paidFixture(['booking_attempts_per_hour' => 1]);
    RateLimiter::clear("booking:{$tenant->id}:127.0.0.1");

    paidSheet($tenant, $offer)->set('consent', true)->call('pay')->assertSet('step', 'pay')->call('cancelPayment');
    paidSheet($tenant, $offer)->set('consent', true)->call('pay')->assertSee(__('booking.errors.too_many'));

    expect(inTenant($tenant, fn () => Appointment::where('status', 'pending_payment')->count()))->toBe(0);
});

it('refuses pay() for a service that takes no payment', function () {
    [$tenant, , $offer] = paidFixture();
    $sheet = paidSheet($tenant, $offer)->set('consent', true);
    inTenant($tenant, fn () => $offer->update(['payment_mode' => 'unpaid']));

    $sheet->call('pay');

    expect(inTenant($tenant, fn () => Appointment::count()))->toBe(0);
});

it('keeps the consent text stored on an old order after the version changes', function () {
    [$tenant, , $offer] = paidFixture(['name' => 'Ayşe Kuaför']);
    paidSheet($tenant, $offer)->set('consent', true)->call('pay')->assertSet('step', 'pay');
    [$text, $version] = inTenant($tenant, fn () => [Order::sole()->consent_text, Order::sole()->consent_version]);

    config(['legal.documents.mesafeli-satis.version' => '2099-01-01']);
    inTenant($tenant, fn () => Offer::query()->whereKey($offer->id)->update(['name' => 'Yeni ad']));

    inTenant($tenant, function () use ($text, $version) {
        expect(Order::sole()->consent_text)->toBe($text)->and(Order::sole()->consent_version)->toBe($version);
    });
    expect(app(ConsentDocuments::class)->version())->toStartWith('2099-01-01+');
});
