<?php

use App\Enums\OrderStatus;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\TenantPaymentAccount;
use App\Models\TenantProfile;
use App\Payments\Checkout\StartCheckout;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    Carbon::setTestNow('2027-01-04 06:00:00');
    config(['payments.driver' => 'iyzico']); // own() builds the real PayTR driver; PayTR itself is faked below
});
afterEach(fn () => Carbon::setTestNow());

/** A Profesyonel tenant on its own PayTR store with a ₺450 package; returns [tenant, order]. */
function paytrOrder(): array
{
    [$tenant, , $service, $customer] = bookingFixture();
    $order = app(CurrentTenant::class)->run($tenant, function () use ($tenant, $service, $customer) {
        TenantProfile::query()->updateOrCreate([], ['headline' => $tenant->name, 'address' => 'Moda Cd. 5, Kadıköy', 'whatsapp_phone' => '+905321110000']);
        TenantPaymentAccount::create(['provider' => 'paytr', 'merchant_id' => '123456', 'api_key' => 'merchant-key', 'secret_key' => 'merchant-salt', 'verified_at' => now()]);
        $package = Offer::factory()->package()->create(['name' => '5 Seans Paketi', 'price_minor' => 45000]);
        $package->packageServices()->attach($service);

        return app(StartCheckout::class)->forPurchase($package, $customer, 'sözleşme', '85.1.2.3')['order'];
    });
    app(CurrentTenant::class)->clear();

    return [$tenant, $order];
}

function paytrStatus(array $answer): void
{
    Http::fake([
        'https://www.paytr.com/odeme/api/get-token' => Http::response(['status' => 'success', 'token' => 'TOKEN123']),
        'https://www.paytr.com/odeme/durum-sorgu' => Http::response($answer),
    ]);
}

function freshOrder(Tenant $tenant, Order $order): Order
{
    return app(CurrentTenant::class)->run($tenant, fn () => $order->fresh());
}

const PAID = ['status' => 'success', 'payment_amount' => '450', 'payment_total' => '450'];
const NOT_YET = ['status' => 'error', 'err_no' => '004', 'err_msg' => 'merchant_oid ile islem bulunamadi'];

it('opens the PayTR iframe for an own-store order', function () {
    paytrStatus(NOT_YET);
    [, $order] = paytrOrder();

    expect($order->provider_token)->toBe($order->id)->and($order->provider_account)->toBe('own');
});

it('does not fail an order on the ok return before PayTR has it', function () {
    paytrStatus(NOT_YET);
    [$tenant, $order] = paytrOrder();

    $this->get("/odeme/paytr/{$order->id}/ok")->assertOk();

    expect(freshOrder($tenant, $order)->status)->toBe(OrderStatus::Pending);
});

it('pays the order on the ok return when the status query confirms it', function () {
    paytrStatus(PAID);
    [$tenant, $order] = paytrOrder();

    $this->get("/odeme/paytr/{$order->id}/ok")->assertOk();

    expect(freshOrder($tenant, $order)->status)->toBe(OrderStatus::Paid);
});

it('fails the order on the fail return', function () {
    paytrStatus(NOT_YET);
    [$tenant, $order] = paytrOrder();

    $this->get("/odeme/paytr/{$order->id}/fail")->assertOk();

    expect(freshOrder($tenant, $order)->status)->toBe(OrderStatus::Failed);
});

it('sends the top window back to the tenant page', function () {
    paytrStatus(NOT_YET);
    [$tenant, $order] = paytrOrder();

    $this->get("/odeme/paytr/{$order->id}/ok")->assertOk()
        ->assertSee('window.top.location.replace', false)->assertSee("/{$tenant->slug}?odeme={$order->id}", false);
});

it('ignores a return for an unknown order', function () {
    $this->get('/odeme/paytr/01jdxyzorder0000000000000a/ok')->assertRedirect('/');
    $this->get('/odeme/paytr/x/maybe')->assertNotFound();
});
