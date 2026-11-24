<?php

use App\Billing\SyncPlanPrices;
use App\Filament\Admin\Resources\Orders\OrderResource;
use App\Filament\Admin\Resources\Orders\Pages\ListOrders;
use App\Filament\Admin\Resources\Refunds\Pages\ListRefunds;
use App\Filament\Admin\Resources\Subscriptions\Pages\ListSubscriptions;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PlanPrice;
use App\Models\Refund;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use App\Tenancy\Rls;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;

use function Pest\Livewire\livewire;

afterEach(fn () => Carbon::setTestNow());

/** Two tenants with one paid order each (₺450, Profesyonel 3%); the second is awaiting payout. */
function adminPaymentsFixture(): array
{
    $orders = [];
    foreach (['Ayşe Kuaför', 'Kadir Berber'] as $i => $name) {
        $fx = paidFixture(['name' => $name]);
        $orders[] = app(CurrentTenant::class)->run($fx[0], function () use ($fx, $i) {
            $customer = Customer::factory()->create(['phone' => '+90532111222'.$i, 'email' => "musteri{$i}@example.com"]);

            return Order::factory()->create([
                'offer_id' => $fx[2]->id, 'customer_id' => $customer->id, 'status' => 'paid', 'paid_at' => now(),
                'amount_minor' => 45000, 'total_minor' => 45000, 'commission_bps' => 300, 'commission_minor' => 1350, 'to_tenant_minor' => 43650,
                'provider_transaction_id' => "trx-{$i}", 'payout_status' => $i === 1 ? 'held' : 'approved',
            ]);
        });
    }
    app(CurrentTenant::class)->clear();
    Filament::setCurrentPanel('admin');
    test()->actingAs(User::factory()->create(['is_superadmin' => true]), 'admin');
    Rls::setBypass(true); // what the admin panel's BypassRls middleware does (livewire tests skip middleware)

    return $orders;
}

it('lists orders across tenants', function () {
    [$approved, $held] = adminPaymentsFixture();

    livewire(ListOrders::class)->assertCanSeeTableRecords([$approved, $held])
        ->assertSee('Ayşe Kuaför')->assertSee('Kadir Berber')->assertSee('₺450')->assertSee('₺13,50')->assertSee('₺436,50')
        ->assertSee(__('earnings.payouts.held'))->assertSee(__('earnings.payouts.approved'))
        ->filterTable('payout', 'awaiting')->assertCanSeeTableRecords([$held])->assertCanNotSeeTableRecords([$approved])
        ->resetTableFilters()->filterTable('payout', 'paid_out')->assertCanSeeTableRecords([$approved])->assertCanNotSeeTableRecords([$held])
        ->resetTableFilters()->filterTable('status', 'paid')->assertCanSeeTableRecords([$approved, $held]);
});

it('hides customer contact details', function () {
    adminPaymentsFixture();

    livewire(ListOrders::class)->assertDontSee('+905321112220')->assertDontSee('musteri0@example.com');
});

it('lists refunds and subscriptions', function () {
    [$approved] = adminPaymentsFixture();
    Rls::setBypass(false);
    app(SyncPlanPrices::class)->handle();
    $price = PlanPrice::where(['plan_code' => 'standart', 'interval' => 'monthly', 'is_current' => true])->sole();
    $tenant = Tenant::query()->findOrFail($approved->tenant_id);
    [$refund, $subscription] = app(CurrentTenant::class)->run($tenant, fn () => [
        Refund::create(['order_id' => $approved->id, 'amount_minor' => 45000, 'commission_minor' => 1350, 'reason' => 'tenant']),
        Subscription::create(['plan_code' => 'standart', 'interval' => 'monthly', 'plan_price_id' => $price->id,
            'status' => 'active', 'provider' => 'fake', 'provider_subscription_ref' => 'sub-1', 'provider_customer_ref' => 'cus-1',
            'current_period_end' => now()->addMonth()]),
    ]);
    app(CurrentTenant::class)->clear();
    Rls::setBypass(true);

    livewire(ListRefunds::class)->assertCanSeeTableRecords([$refund])->assertSee('Ayşe Kuaför')->assertSee('₺450')->assertSee('₺13,50');
    livewire(ListSubscriptions::class)->assertCanSeeTableRecords([$subscription])->assertSee('Ayşe Kuaför')
        ->assertSee(__('admin.subscriptions.statuses.active'));
});

it('is read only', function () {
    adminPaymentsFixture();

    expect(OrderResource::canCreate())->toBeFalse()
        ->and(array_keys(OrderResource::getPages()))->toBe(['index']);
});

it('stays out of reach of tenants', function () {
    [$tenant] = bookingFixture();
    actAsEsnafFor($tenant);

    $this->get('/admin/orders')->assertRedirect(Filament::getPanel('admin')->getLoginUrl());
});
