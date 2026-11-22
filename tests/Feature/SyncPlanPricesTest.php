<?php

use App\Billing\SyncPlanPrices;
use App\Billing\SyncPlanPricesJob;
use App\Enums\BillingInterval;
use App\Filament\Admin\Resources\Plans\Pages\EditPlan;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\User;
use App\Payments\SubscriptionGateway;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Queue;

use function Pest\Livewire\livewire;

it('creates plans for paid packages only', function () {
    expect(app(SyncPlanPrices::class)->handle())->toBe(4);

    $gateway = app(SubscriptionGateway::class);
    // One product for all packages: iyzico upgrades only between plans of the same product (review I11).
    expect($gateway->callsTo('createProduct'))->toHaveCount(1)
        ->and($gateway->callsTo('createPricingPlan'))->toHaveCount(4)
        ->and(PlanPrice::where('plan_code', 'baslangic')->exists())->toBeFalse();

    $standartYearly = PlanPrice::where(['plan_code' => 'standart', 'interval' => BillingInterval::Yearly, 'is_current' => true])->sole();
    expect($standartYearly->price_minor)->toBe(Plan::find('standart')->yearly_price_minor)
        ->and($standartYearly->provider_plan_ref)->toStartWith('plan-');
});

it('creates a new pricing plan when a price changes and keeps the old one for existing subscribers', function () {
    app(SyncPlanPrices::class)->handle();
    $old = PlanPrice::where(['plan_code' => 'standart', 'interval' => BillingInterval::Monthly, 'is_current' => true])->sole();

    Plan::find('standart')->update(['monthly_price_minor' => 34900]);
    expect(app(SyncPlanPrices::class)->handle())->toBe(1);

    $new = PlanPrice::where(['plan_code' => 'standart', 'interval' => BillingInterval::Monthly, 'is_current' => true])->sole();
    expect($new->price_minor)->toBe(34900)
        ->and($new->provider_product_ref)->toBe($old->provider_product_ref)
        ->and($old->fresh()->is_current)->toBeFalse()
        ->and(app(SubscriptionGateway::class)->callsTo('createProduct'))->toHaveCount(1);
});

it('is a no-op when prices did not change', function () {
    app(SyncPlanPrices::class)->handle();

    expect(app(SyncPlanPrices::class)->handle())->toBe(0);
});

it('queues a sync when the superadmin saves a plan', function () {
    Queue::fake();
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['is_superadmin' => true]), 'admin');

    livewire(EditPlan::class, ['record' => 'standart'])->fillForm(['monthly_price' => '349'])->call('save')->assertHasNoFormErrors();

    Queue::assertPushed(SyncPlanPricesJob::class);
});

it('runs from the command line', function () {
    $this->artisan('bukla:billing-sync')->expectsOutputToContain('4')->assertSuccessful();
});
