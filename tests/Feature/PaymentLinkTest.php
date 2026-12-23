<?php

use App\Filament\Esnaf\Resources\Customers\Pages\EditCustomer;
use App\Livewire\PaymentLinkSheet;
use App\Messaging\SendCustomerMessage;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\CustomerPackage;
use App\Models\Offer;
use App\Models\Order;
use App\Models\StaffMember;
use App\Models\Tenant;
use App\Models\User;
use App\Payments\PaymentGateway;
use App\Tenancy\CurrentTenant;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

use function Pest\Livewire\livewire;

beforeEach(fn () => Mail::fake());
afterEach(fn () => Carbon::setTestNow());

/** paidFixture + a ₺600 four-session package for the fixture's customer. */
function linkFixture(): array
{
    [$tenant, , $service, $customer] = paidFixture();
    $package = app(CurrentTenant::class)->run($tenant, function () use ($service) {
        $package = Offer::factory()->package()->create(['name' => '4 Seans Paketi', 'price_minor' => 60000, 'session_count' => 4]);
        $package->packageServices()->attach($service);

        return $package;
    });

    return [$tenant, $service, $customer, $package];
}

function linkFor(Tenant $tenant, Customer $customer, Offer $offer): string
{
    return app(CurrentTenant::class)->run($tenant, fn () => $customer->paymentLinkUrl($tenant, $offer));
}

it('pays a package through a signed link without an OTP', function () {
    [$tenant, , $customer, $package] = linkFixture();
    $url = linkFor($tenant, $customer, $package);
    app(CurrentTenant::class)->clear();

    $this->get($url)->assertOk()->assertSee('4 Seans Paketi')->assertSee('₺600')->assertDontSee($customer->phone);

    Livewire::test(PaymentLinkSheet::class, ['tenantId' => $tenant->id, 'offerId' => $package->id, 'customerId' => $customer->id])
        ->call('pay')->assertHasErrors(['consent'])
        ->set('consent', true)->call('pay')->assertSet('step', 'pay');

    $order = app(CurrentTenant::class)->run($tenant, fn () => Order::sole());
    expect($order->customer_id)->toBe($customer->id);
    app(PaymentGateway::class)->settle($order->provider_token, paid: true);
    $this->post('/odeme/donus', ['token' => $order->provider_token]);

    expect(app(CurrentTenant::class)->run($tenant, fn () => CustomerPackage::query()->where('order_id', $order->id)->value('sessions_total')))->toBe(4);
});

it('limits payment attempts per visitor with the tenant\'s booking limit', function () {
    [$tenant, , $customer, $package] = linkFixture();
    $tenant->forceFill(['booking_attempts_per_hour' => 1])->save();
    $params = ['tenantId' => $tenant->id, 'offerId' => $package->id, 'customerId' => $customer->id];
    app(CurrentTenant::class)->clear();

    Livewire::test(PaymentLinkSheet::class, $params)->set('consent', true)->call('pay')->assertSet('step', 'pay');
    Livewire::test(PaymentLinkSheet::class, $params)->set('consent', true)->call('pay')
        ->assertSet('step', 'consent')->assertSet('error', __('booking.errors.too_many'));

    expect(app(CurrentTenant::class)->run($tenant, fn () => Order::count()))->toBe(1);
});

it('refuses an expired or tampered link', function () {
    [$tenant, , $customer, $package] = linkFixture();
    $url = linkFor($tenant, $customer, $package);
    app(CurrentTenant::class)->clear();

    $this->get(str_replace("c={$customer->id}", 'c='.($customer->id + 1), $url))->assertForbidden();

    Carbon::setTestNow(now()->addDays(config('payments.link_ttl_days'))->addMinute());
    $this->get($url)->assertForbidden();
});

it('keeps the customer and the offer of the link fixed', function () {
    [$tenant, , $customer, $package] = linkFixture();
    app(CurrentTenant::class)->clear();

    Livewire::test(PaymentLinkSheet::class, ['tenantId' => $tenant->id, 'offerId' => $package->id, 'customerId' => $customer->id])
        ->set('customerId', $customer->id + 1);
})->throws(Exception::class);

it('says the offer is no longer for sale', function () {
    [$tenant, , $customer, $package] = linkFixture();
    $url = linkFor($tenant, $customer, $package);
    app(CurrentTenant::class)->run($tenant, fn () => $package->update(['is_active' => false]));
    app(CurrentTenant::class)->clear();

    $this->get($url)->assertOk()->assertSee(__('payment_link.unavailable'))->assertDontSee(__('payment_link.pay'));
    Livewire::test(PaymentLinkSheet::class, ['tenantId' => $tenant->id, 'offerId' => $package->id, 'customerId' => $customer->id])
        ->set('consent', true)->call('pay')->assertSet('step', 'unavailable');
    expect(app(CurrentTenant::class)->run($tenant, fn () => Order::count()))->toBe(0);
});

it('does not offer services through a link', function () {
    [$tenant, $service, $customer] = linkFixture();
    $url = linkFor($tenant, $customer, $service);
    app(CurrentTenant::class)->clear();

    $this->get($url)->assertNotFound();
});

it('sends the link from the customer page', function () {
    [$tenant, $service, $customer, $package] = linkFixture();
    actAsEsnafFor($tenant);
    Bus::fake([SendCustomerMessage::class]);

    livewire(EditCustomer::class, ['record' => $customer->id])
        ->callAction('sendPaymentLink', ['offer_id' => $service->id])->assertHasActionErrors(['offer_id']);
    livewire(EditCustomer::class, ['record' => $customer->id])
        ->callAction('sendPaymentLink', ['offer_id' => $package->id])->assertHasNoActionErrors();

    Bus::assertDispatchedTimes(SendCustomerMessage::class, 1);
    Bus::assertDispatched(SendCustomerMessage::class, fn (SendCustomerMessage $job) => $job->kind === 'payment_link'
        && $job->customerId === $customer->id
        && $job->params[2] === '4 Seans Paketi'
        && str_contains($job->params[3], tenantUrl($tenant->slug, "/ode/{$package->id}")) && str_contains($job->params[3], 'signature='));
});

it('does not give staff the payment link action', function () {
    [$tenant, , $customer] = linkFixture();
    [$staffUser] = staffWithCustomer($tenant, $customer);
    $this->actingAs($staffUser);
    Filament::setCurrentPanel('esnaf');
    Filament::setTenant($tenant);
    app(CurrentTenant::class)->set($tenant);

    livewire(EditCustomer::class, ['record' => $customer->id])->assertActionHidden('sendPaymentLink');
});

/** A staff user linked to the fixture's staff member, with an appointment for the customer (so they may see them). */
function staffWithCustomer(Tenant $tenant, Customer $customer): array
{
    $user = User::factory()->create();
    $user->tenants()->attach($tenant, ['role' => 'staff']);
    app(CurrentTenant::class)->run($tenant, function () use ($user, $customer) {
        $staff = StaffMember::query()->firstOrFail();
        $staff->update(['user_id' => $user->id]);
        Appointment::factory()->create([
            'staff_member_id' => $staff->id, 'offer_id' => Offer::query()->where('type', 'service')->value('id'), 'customer_id' => $customer->id,
            'starts_at' => '2027-01-05 08:00:00', 'ends_at' => '2027-01-05 08:30:00', 'blocked_until' => '2027-01-05 08:30:00', 'status' => 'confirmed',
        ]);
    });

    return [$user];
}

it('never lets the browser set the payment form markup or the step', function (string $property, string $value) {
    [$tenant, , $customer, $package] = linkFixture();
    app(CurrentTenant::class)->clear();

    Livewire::test(PaymentLinkSheet::class, ['tenantId' => $tenant->id, 'offerId' => $package->id, 'customerId' => $customer->id])
        ->set($property, $value);
})->with([
    'markup' => ['checkoutHtml', '<script>alert(1)</script>'],
    'step' => ['step', 'pay'],
])->throws(CannotUpdateLockedPropertyException::class);
