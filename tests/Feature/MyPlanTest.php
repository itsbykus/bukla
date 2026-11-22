<?php

use App\Enums\BillingInterval;
use App\Enums\SubscriptionStatus;
use App\Filament\Esnaf\Pages\MyPlan;
use App\Models\Subscription;
use App\Models\User;
use App\Payments\SubscriptionGateway;
use Illuminate\Support\Carbon;

use function Pest\Livewire\livewire;

afterEach(fn () => Carbon::setTestNow());

function billingForm(array $override = []): array
{
    return $override + [
        'plan_code' => 'standart', 'interval' => 'monthly',
        'name' => 'Ayşe', 'surname' => 'Yılmaz', 'email' => 'ayse@example.com', 'gsm_number' => '0532 123 45 67',
        'address' => 'Moda Cad. 1', 'city' => 'İstanbul', 'identity_number' => null,
    ];
}

beforeEach(function () {
    Carbon::setTestNow('2027-01-04 06:00:00');
    [$this->tenant] = bookingFixture(['plan_code' => 'baslangic', 'slug' => 'paketli']);
    $this->owner = actAsEsnafFor($this->tenant);
});

/** Opens the subscription form and finishes it the way the provider would. */
function subscribe(array $override = []): Subscription
{
    livewire(MyPlan::class)->fillForm(billingForm($override))->call('subscribe')
        ->assertHasNoFormErrors()->assertSee('data-checkout-form', false);

    $subscription = Subscription::query()->latest('id')->first();
    app(SubscriptionGateway::class)->settleSubscription($subscription->provider_token, 'ACTIVE');
    test()->post('/abonelik/donus', ['token' => $subscription->provider_token])->assertRedirect(MyPlan::getUrl(panel: 'esnaf', tenant: test()->tenant));

    return $subscription->fresh();
}

it('subscribes to Standart monthly and switches the plan', function () {
    $subscription = subscribe();

    [$request] = app(SubscriptionGateway::class)->callsTo('startSubscriptionCheckout')[0];
    expect($request->customer->identityNumber)->toBe('11111111111')
        ->and($request->customer->gsmNumber)->toBe('+905321234567')
        ->and($request->callbackUrl)->toBe(route('subscription.return'))
        ->and($subscription->status)->toBe(SubscriptionStatus::Active)
        ->and($subscription->interval)->toBe(BillingInterval::Monthly)
        ->and($subscription->current_period_end->toDateString())->toBe('2027-02-04')
        ->and($this->tenant->fresh()->plan_code)->toBe('standart');

    livewire(MyPlan::class)->assertSee(__('billing.status.active', ['plan' => 'Standart', 'interval' => 'aylık', 'date' => '4 Şubat 2027']));
});

it('shows the yearly price with two months free', function () {
    livewire(MyPlan::class)->assertSee('₺2.990')->assertSee(__('billing.two_months_free'));

    $subscription = subscribe(['interval' => 'yearly']);
    expect($subscription->planPrice->price_minor)->toBe(299000)
        ->and($subscription->current_period_end->toDateString())->toBe('2028-01-04');
});

it('refuses a second open subscription', function () {
    subscribe();

    livewire(MyPlan::class)->fillForm(billingForm(['plan_code' => 'profesyonel']))->call('subscribe')
        ->assertNotified(__('billing.errors.already_subscribed'));

    expect(Subscription::count())->toBe(1);
});

it('replaces a subscription form that was never finished', function () {
    livewire(MyPlan::class)->fillForm(billingForm())->call('subscribe');
    subscribe(['plan_code' => 'profesyonel']);

    expect(Subscription::where('status', SubscriptionStatus::Cancelled)->count())->toBe(1)
        ->and($this->tenant->fresh()->plan_code)->toBe('profesyonel');
});

it('changes plan within the same interval', function () {
    $subscription = subscribe();

    livewire(MyPlan::class)->callAction('changePlan', ['plan_code' => 'profesyonel'])->assertHasNoActionErrors();

    [$ref, $newPlanRef] = app(SubscriptionGateway::class)->callsTo('changePlan')[0];
    expect($ref)->toBe($subscription->provider_subscription_ref)
        ->and($newPlanRef)->toBe($subscription->fresh()->planPrice->provider_plan_ref)
        ->and($subscription->fresh()->plan_code)->toBe('profesyonel')
        ->and($this->tenant->fresh()->plan_code)->toBe('profesyonel');
});

it('cancels at the end of the period', function () {
    $subscription = subscribe();

    livewire(MyPlan::class)->callAction('cancel');

    expect($subscription->fresh()->status)->toBe(SubscriptionStatus::Cancelled)
        ->and($subscription->fresh()->cancel_at_period_end)->toBeTrue()
        ->and($this->tenant->fresh()->plan_code)->toBe('standart')
        ->and(app(SubscriptionGateway::class)->callsTo('cancelSubscription')[0][0])->toBe($subscription->provider_subscription_ref);
});

it('is only for the owner', function () {
    $staff = User::factory()->create();
    $staff->tenants()->attach($this->tenant, ['role' => 'staff']);
    $this->actingAs($staff);

    expect(MyPlan::canAccess())->toBeFalse();
});

// Review C2
it('lets the esnaf try again after a declined first card', function () {
    livewire(MyPlan::class)->fillForm(billingForm())->call('subscribe');
    $declined = Subscription::sole();
    app(SubscriptionGateway::class)->settleSubscription($declined->provider_token, 'CANCELED');
    $this->post('/abonelik/donus', ['token' => $declined->provider_token]);

    livewire(MyPlan::class)->assertSee(__('billing.status.free', ['plan' => 'Başlangıç']))->assertSee(__('billing.subscribe'));
    $subscription = subscribe();

    expect($subscription->status)->toBe(SubscriptionStatus::Active)->and($this->tenant->fresh()->plan_code)->toBe('standart');
});

// Review I7
it('completes a paid form whose return was lost instead of opening a second subscription', function () {
    livewire(MyPlan::class)->fillForm(billingForm())->call('subscribe');
    $first = Subscription::sole();
    app(SubscriptionGateway::class)->settleSubscription($first->provider_token, 'ACTIVE'); // paid; browser closed

    livewire(MyPlan::class)->fillForm(billingForm(['plan_code' => 'profesyonel']))->call('subscribe')
        ->assertNotified(__('billing.errors.already_subscribed'));

    expect($first->fresh()->status)->toBe(SubscriptionStatus::Active)
        ->and(Subscription::count())->toBe(1)
        ->and($this->tenant->fresh()->plan_code)->toBe('standart')
        ->and(app(SubscriptionGateway::class)->callsTo('startSubscriptionCheckout'))->toHaveCount(1);
});
