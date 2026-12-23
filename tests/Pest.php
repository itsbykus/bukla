<?php

use App\Booking\BookAppointment;
use App\Booking\CustomerData;
use App\Customers\Otp\OtpSender;
use App\Enums\LocationMode;
use App\Models\Customer;
use App\Models\CustomerPackage;
use App\Models\Offer;
use App\Models\Order;
use App\Models\PayoutProfile;
use App\Models\StaffMember;
use App\Models\Tenant;
use App\Models\TenantProfile;
use App\Models\User;
use App\Models\WorkingHour;
use App\Payments\Checkout\CompleteCheckout;
use App\Payments\Checkout\StartCheckout;
use App\Payments\Data\Buyer;
use App\Payments\Data\CheckoutRequest;
use App\Payments\PaymentGateway;
use App\Support\Money;
use App\Support\PhoneNumber;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->afterEach(function () {
        if (app()->bound(CurrentTenant::class)) {
            app(CurrentTenant::class)->clear();
        }
    })
    ->in('Feature');

/** Enters the code the sheet just sent, if the sheet is waiting for one (Faz 4 phone verification). */
Testable::macro('passOtp', function () {
    /** @var Testable $this */
    if ($this->get('step') !== 'verify') {
        return $this;
    }
    $code = app(OtpSender::class)->lastCodeFor((string) PhoneNumber::normalize((string) $this->get('phone')));

    return $this->set('code', $code)->call('verify');
});

/**
 * A tenant with one staff member (Mon–Sat 09:00–18:00), one 30-minute unpaid in-person
 * service linked to that staff member, and one customer. Leaves no tenant context set.
 *
 * @return array{0: Tenant, 1: StaffMember, 2: Offer, 3: Customer}
 */
function bookingFixture(array $tenantAttributes = []): array
{
    // Professional plan by default: several tests add more staff (the DB enforces plan staff limits).
    $tenant = Tenant::factory()->create($tenantAttributes + ['plan_code' => 'profesyonel']);

    return app(CurrentTenant::class)->run($tenant, function () use ($tenant) {
        $staff = StaffMember::factory()->create(['name' => 'Kadir']);
        foreach (range(1, 6) as $weekday) {
            WorkingHour::create([
                'staff_member_id' => $staff->id, 'weekday' => $weekday, 'starts_at' => '09:00', 'ends_at' => '18:00',
            ]);
        }
        $offer = Offer::factory()->create(['duration_minutes' => 30, 'buffer_minutes' => 0]);
        $offer->staffMembers()->attach($staff);
        $customer = Customer::factory()->create();

        return [$tenant, $staff, $offer, $customer];
    });
}

/** A public tenant page on its subdomain, as the app builds it: tenantUrl('kadirberber', '/magaza'). */
function tenantUrl(string $slug, string $path = '/'): string
{
    return rtrim(route('public.bio', ['slug' => $slug]), '/').$path;
}

/** Signs in as the owner of a new tenant inside the esnaf panel (livewire tests skip panel middleware). */
function actAsEsnaf(array $tenantAttributes = []): Tenant
{
    $tenant = Tenant::factory()->create($tenantAttributes);
    $owner = User::factory()->create();
    $owner->tenants()->attach($tenant, ['role' => 'owner']);
    test()->actingAs($owner);
    Filament::setCurrentPanel('esnaf');
    Filament::setTenant($tenant);
    app(CurrentTenant::class)->set($tenant);

    return $tenant;
}

/** Signs in as the owner of an existing tenant inside the esnaf panel. */
function actAsEsnafFor(Tenant $tenant): User
{
    $owner = User::factory()->create();
    $owner->tenants()->attach($tenant, ['role' => 'owner']);
    test()->actingAs($owner);
    Filament::setCurrentPanel('esnaf');
    Filament::setTenant($tenant);
    app(CurrentTenant::class)->set($tenant);

    return $owner;
}

/** A ₺450 checkout split ₺414 to the sub-merchant (8% commission). */
function fakeCheckoutRequest(string $orderId = '01ORDER'): CheckoutRequest
{
    return new CheckoutRequest(
        orderId: $orderId,
        amount: Money::of(45000, 'TRY'),
        itemId: 'offer-1',
        itemName: 'Saç kesimi',
        subMerchantKey: 'sm-1',
        subMerchantPrice: Money::of(41400, 'TRY'),
        buyer: new Buyer('1', 'Zeynep', 'Kaya', 'noreply@bukla.app', '+905321234567', 'Moda', '127.0.0.1'),
        callbackUrl: 'https://bukla.test/odeme/donus',
    );
}

/** Monday 2027-01-04 09:00 Istanbul; paid tenant; ₺450 full-payment service. */
function paidFixture(array $tenantAttributes = []): array
{
    Carbon::setTestNow('2027-01-04 06:00:00');
    $fx = bookingFixture($tenantAttributes);
    app(CurrentTenant::class)->run($fx[0], function () use ($fx) {
        PayoutProfile::factory()->active()->create();
        $fx[2]->update(['price_minor' => 45000, 'payment_mode' => 'full']);
    });

    return $fx;
}

/** A held 08:00 UTC (11.00 Istanbul) appointment with its pending order, like after "Öde". */
function pendingOrder(array $fx, string $phone = '+905321234567', string $utc = '2027-01-04 08:00:00'): Order
{
    [$tenant, , $offer] = $fx;

    return app(CurrentTenant::class)->run($tenant, function () use ($offer, $phone, $utc) {
        $appointment = app(BookAppointment::class)->handle($offer->fresh(), null, CarbonImmutable::parse($utc), new CustomerData('Zeynep Kaya', $phone), LocationMode::InPerson);

        return app(StartCheckout::class)->handle($appointment, 'Sözleşme metni', '127.0.0.1')['order'];
    });
}

/** A paid order (₺450, 8%) for a confirmed 08:00–08:30 UTC appointment on Monday 2027-01-04. */
function paidOrder(array $fx, string $phone = '+905321234567', string $utc = '2027-01-04 08:00:00'): Order
{
    $order = pendingOrder($fx, $phone, $utc);
    app(PaymentGateway::class)->settle($order->provider_token, paid: true);

    return app(CurrentTenant::class)->run($fx[0], fn () => app(CompleteCheckout::class)->handle($order->fresh()));
}

/** paidFixture + a ₺1.500, 5-session, 90-day package covering the ₺450 service. */
function packageFixture(array $tenantAttributes = []): array
{
    $fx = paidFixture($tenantAttributes);
    $fx[] = app(CurrentTenant::class)->run($fx[0], function () use ($fx) {
        $package = Offer::factory()->package()->create(['name' => '5 Seans Paketi', 'price_minor' => 150000]);
        $package->packageServices()->attach($fx[2]);

        return $package;
    });

    return $fx; // [tenant, staff, service, customer, package]
}

/** A paid package balance (5 sessions, 90 days) owned by the customer with this phone. */
function ownedPackage(array $fx, string $phone = '+905321234567', array $attributes = []): CustomerPackage
{
    [$tenant, , , , $package] = $fx;

    return app(CurrentTenant::class)->run($tenant, function () use ($package, $phone, $attributes) {
        $customer = Customer::query()->firstOrCreate(['phone' => $phone], ['name' => 'Zeynep Kaya']);
        $order = Order::factory()->create([
            'offer_id' => $package->id, 'customer_id' => $customer->id, 'status' => 'paid', 'paid_at' => now(),
            'amount_minor' => 150000, 'total_minor' => 150000, 'commission_minor' => 12000, 'to_tenant_minor' => 138000,
        ]);

        return CustomerPackage::factory()->create($attributes + [
            'customer_id' => $customer->id, 'offer_id' => $package->id, 'order_id' => $order->id,
        ]);
    });
}

/** A public page tenant ("Kadir Berber", slug kadirberber) with a profile and $offers offers. Shared by the page and legal tests. */
function publicTenant(array $attributes = [], int $offers = 0): Tenant
{
    [$tenant] = bookingFixture($attributes + ['name' => 'Kadir Berber', 'slug' => 'kadirberber']);
    app(CurrentTenant::class)->run($tenant, function () use ($offers) {
        Offer::query()->delete();
        Offer::factory()->count($offers)->create();
        TenantProfile::create(['headline' => 'Moda, Kadıköy', 'bio' => 'Usta eller, sakin salon.']);
    });

    return $tenant;
}
