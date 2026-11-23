<?php

use App\Enums\OrderStatus;
use App\Filament\Esnaf\Pages\Earnings as EarningsPage;
use App\Models\CustomerPackage;
use App\Models\Order;
use App\Models\User;
use App\Panel\Earnings;
use App\Payments\PaymentGateway;
use App\Payments\RefundOrder;
use App\Support\Money;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Carbon;

use function Pest\Livewire\livewire;

afterEach(fn () => Carbon::setTestNow());

/** A paid package order (₺1.500) with its balance, like after checkout. */
function soldPackage(array $fx, array $balance = []): Order
{
    $balanceRow = ownedPackage($fx, attributes: $balance);

    return app(CurrentTenant::class)->run($fx[0], function () use ($balanceRow) {
        $order = Order::query()->findOrFail($balanceRow->order_id);
        $order->forceFill(['provider_transaction_id' => 'trx-pkg', 'payout_status' => 'held'])->save();

        return $order;
    });
}

it('lists orders with what the tenant keeps', function () {
    $fx = paidFixture();
    $order = paidOrder($fx); // ₺450, Profesyonel 3% → ₺436,50
    actAsEsnafFor($fx[0]);

    livewire(EarningsPage::class)->assertCanSeeTableRecords([$order])
        ->assertSee('₺450')->assertSee('₺13,50')->assertSee('₺436,50');
});

it('counts a partial refund the same everywhere', function () {
    $fx = paidFixture();
    $order = paidOrder($fx);
    app(CurrentTenant::class)->run($fx[0], fn () => app(RefundOrder::class)->handle($order->fresh(), Money::of(22500, 'TRY'), 'tenant'));
    actAsEsnafFor($fx[0]);

    // ₺436,50 − (₺225 − ₺6,75 commission back) = ₺218,25
    expect(app(Earnings::class)->thisMonth($fx[0]))->toBe(21825);
    livewire(EarningsPage::class)->assertSee('₺218,25');
});

it('refunds an unused package and closes its balance', function () {
    $fx = packageFixture();
    $order = soldPackage($fx);
    actAsEsnafFor($fx[0]);

    livewire(EarningsPage::class)->callTableAction('refund', $order)->assertHasNoTableActionErrors();

    expect($order->fresh()->status)->toBe(OrderStatus::Refunded)
        ->and(CustomerPackage::query()->where('order_id', $order->id)->sole()->expires_at->lte(now()))->toBeTrue();
});

it('does not offer a refund for a used package or an appointment order', function () {
    $fx = packageFixture();
    $used = soldPackage($fx, ['sessions_used' => 1]);
    $appointmentOrder = paidOrder($fx);
    actAsEsnafFor($fx[0]);

    livewire(EarningsPage::class)->assertTableActionHidden('refund', $used)->assertTableActionHidden('refund', $appointmentOrder);
});

it('is for owners only', function () {
    [$tenant] = bookingFixture();
    $staff = User::factory()->create();
    $staff->tenants()->attach($tenant, ['role' => 'staff']);
    actAsEsnafFor($tenant);
    $this->actingAs($staff);

    expect(EarningsPage::canAccess())->toBeFalse();
    $this->get(EarningsPage::getUrl(tenant: $tenant))->assertForbidden();
});

// Security review: check, close and refund in one locked transaction; a refused refund leaves the balance open.
it('keeps the balance open when the refund fails', function () {
    $fx = packageFixture();
    $order = soldPackage($fx);
    actAsEsnafFor($fx[0]);
    $expires = CustomerPackage::query()->where('order_id', $order->id)->sole()->expires_at;
    app(PaymentGateway::class)->failNext('refundItem');

    livewire(EarningsPage::class)->callTableAction('refund', $order);

    expect($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and(CustomerPackage::query()->where('order_id', $order->id)->sole()->expires_at->equalTo($expires))->toBeTrue();
});

it('refuses the refund when a session was used meanwhile', function () {
    $fx = packageFixture();
    $order = soldPackage($fx);
    actAsEsnafFor($fx[0]);
    $page = livewire(EarningsPage::class);
    CustomerPackage::query()->where('order_id', $order->id)->update(['sessions_used' => 1]); // a booking slipped in

    expect(EarningsPage::refundPackageOrder($order->fresh()))->toBeFalse()
        ->and($order->fresh()->status)->toBe(OrderStatus::Paid);
});
