<?php

use App\Booking\BookAppointment;
use App\Booking\CustomerData;
use App\Enums\LocationMode;
use App\Filament\Esnaf\Resources\Appointments\AppointmentResource;
use App\Livewire\TenantDatabaseNotifications;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Offer;
use App\Models\Order;
use App\Models\PushSubscription;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\Channels\WebPushChannel;
use App\Notifications\NewAppointment;
use App\Notifications\NewSale;
use App\Payments\Checkout\FulfilPurchase;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\SubscriptionInterface;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;

beforeEach(fn () => Mail::fake());
afterEach(fn () => Carbon::setTestNow());

function memberOf(Tenant $tenant, string $role): User
{
    $user = User::factory()->create();
    $user->tenants()->attach($tenant, ['role' => $role]);

    return $user;
}

/** Monday 2027-01-04 09.00 Istanbul; the tenant's owner and a barber linked to the staff member. */
function notifyFixture(): array
{
    Carbon::setTestNow('2027-01-04 06:00:00');
    [$tenant, $staff, $offer] = bookingFixture();
    $owner = memberOf($tenant, 'owner');
    $barber = memberOf($tenant, 'staff');
    app(CurrentTenant::class)->run($tenant, fn () => $staff->update(['user_id' => $barber->id]));

    return [$tenant, $offer, $owner, $barber];
}

function bookAt(Tenant $tenant, Offer $offer, string $utc): Appointment
{
    return app(CurrentTenant::class)->run($tenant, fn () => app(BookAppointment::class)->handle(
        $offer->fresh(), null, CarbonImmutable::parse($utc), new CustomerData('Zeynep Kaya', '+905321234567', verified: true), LocationMode::InPerson,
    ));
}

function pushSubscriptionFor(User $user, string $endpoint): PushSubscription
{
    return PushSubscription::create(['user_id' => $user->id, 'endpoint' => $endpoint, 'public_key' => 'p256dh-key', 'auth_token' => 'auth-key']);
}

it('notifies the owner and the staff member of a new booking, not the person who entered it', function () {
    Notification::fake();
    [$tenant, $offer, $owner, $barber] = notifyFixture();
    $otherStaff = memberOf($tenant, 'staff');

    bookAt($tenant, $offer, '2027-01-05 08:00:00');
    Notification::assertSentTo([$owner, $barber], NewAppointment::class);
    Notification::assertNotSentTo($otherStaff, NewAppointment::class);

    // The owner enters a booking in the panel: only the barber hears of it.
    Notification::fake();
    $this->actingAs($owner);
    bookAt($tenant, $offer, '2027-01-05 09:00:00');
    Notification::assertNotSentTo($owner, NewAppointment::class);
    Notification::assertSentTo($barber, NewAppointment::class);
});

it('notifies the owner of a sale', function () {
    Notification::fake();
    [$tenant, , $owner, $barber] = notifyFixture();
    $order = app(CurrentTenant::class)->run($tenant, function () {
        $package = Offer::factory()->package()->create(['name' => 'Beslenme Rehberi', 'price_minor' => 25000]);

        return Order::factory()->create([
            'offer_id' => $package->id, 'customer_id' => Customer::factory()->create()->id,
            'amount_minor' => 25000, 'total_minor' => 25000, 'commission_bps' => 300, 'commission_minor' => 750, 'to_tenant_minor' => 24250,
            'status' => 'paid', 'paid_at' => now(),
        ]);
    });

    app(CurrentTenant::class)->run($tenant, fn () => app(FulfilPurchase::class)->handle($order));

    Notification::assertSentTo($owner, NewSale::class, function (NewSale $n) use ($owner) {
        expect($n->toWebPush($owner))->toMatchArray(['title' => 'Yeni satış', 'body' => 'Beslenme Rehberi, ₺250']);

        return true;
    });
    Notification::assertNotSentTo($barber, NewSale::class);
});

it('stores the bell notification with a link to the appointment', function () {
    [$tenant, $offer, $owner] = notifyFixture();

    bookAt($tenant, $offer, '2027-01-05 08:00:00');

    $data = $owner->notifications()->sole()->data;
    expect($data['title'])->toBe('Yeni randevu')
        ->and($data['body'])->toBe('Zeynep Kaya, '.$offer->name.', 5 Ocak 11.00')
        ->and($data['actions'][0]['url'])->toBe(AppointmentResource::getUrl('index', panel: 'esnaf', tenant: $tenant));
});

it('saves and removes a push subscription for the signed-in user only', function () {
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $body = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc', 'keys' => ['p256dh' => 'p256dh-key', 'auth' => 'auth-key']];

    $this->postJson('/panel/push', $body)->assertUnauthorized();
    $this->actingAs($alice)->postJson('/panel/push', ['endpoint' => 'http://insecure.example.com'] + $body)->assertUnprocessable();
    foreach (['https://10.0.0.5/push', 'https://fcm.googleapis.com.evil.test/x', 'https://evilpush.apple.com/x'] as $endpoint) {
        $this->actingAs($alice)->postJson('/panel/push', ['endpoint' => $endpoint] + $body)->assertUnprocessable(); // only browser push services
    }
    $this->actingAs($alice)->postJson('/panel/push', ['endpoint' => 'https://web.push.apple.com/QGx'] + $body)->assertNoContent();
    PushSubscription::query()->delete();
    $this->actingAs($alice)->postJson('/panel/push', $body)->assertNoContent();
    $this->actingAs($alice)->postJson('/panel/push', $body)->assertNoContent(); // same browser again
    expect(PushSubscription::sole()->only(['user_id', 'public_key', 'auth_token']))
        ->toBe(['user_id' => $alice->id, 'public_key' => 'p256dh-key', 'auth_token' => 'auth-key']);

    $this->actingAs($bob)->deleteJson('/panel/push', ['endpoint' => $body['endpoint']])->assertNoContent();
    expect(PushSubscription::count())->toBe(1);

    $this->actingAs($alice)->deleteJson('/panel/push', ['endpoint' => $body['endpoint']])->assertNoContent();
    expect(PushSubscription::count())->toBe(0);
});

it('drops an expired subscription and keeps sending to the others', function () {
    [$tenant, $offer, $owner] = notifyFixture();
    $appointment = bookAt($tenant, $offer, '2027-01-05 08:00:00');
    foreach (['gone', 'broken', 'fine'] as $name) {
        pushSubscriptionFor($owner, "https://push.example.com/{$name}");
    }
    $fake = new class extends WebPush
    {
        public array $sent = [];

        public function __construct() {}

        public function sendOneNotification(SubscriptionInterface $subscription, ?string $payload = null, array $options = [], array $auth = []): MessageSentReport
        {
            $this->sent[] = [$subscription->getEndpoint(), json_decode($payload, true)];
            $status = match (basename($subscription->getEndpoint())) {
                'gone' => 410, 'broken' => 500, default => 201
            };

            return new MessageSentReport(new Request('POST', $subscription->getEndpoint()), new Response($status), $status < 300, (string) $status);
        }
    };
    // The real binding builds with generated keys (no redirects, short timeout); the fake replaces it below.
    $keys = VAPID::createVapidKeys();
    config(['services.webpush' => ['public_key' => $keys['publicKey'], 'private_key' => $keys['privateKey'], 'subject' => 'https://bukla.test']]);
    expect(app(WebPush::class))->toBeInstanceOf(WebPush::class);
    app()->instance(WebPush::class, $fake);

    app(WebPushChannel::class)->send($owner, new NewAppointment($appointment->id, $tenant->id));

    expect(array_column($fake->sent, 0))->toBe(['https://push.example.com/gone', 'https://push.example.com/broken', 'https://push.example.com/fine'])
        ->and($fake->sent[2][1])->toMatchArray(['title' => 'Yeni randevu', 'url' => AppointmentResource::getUrl('index', panel: 'esnaf', tenant: $tenant)])
        ->and(PushSubscription::query()->orderBy('id')->pluck('endpoint')->all())->toBe(['https://push.example.com/broken', 'https://push.example.com/fine']);
});

it('serves the service worker from the site root', function () {
    $this->get('/sw.js')->assertOk()
        ->assertHeader('Service-Worker-Allowed', '/')
        ->assertHeader('Content-Type', 'application/javascript; charset=UTF-8')
        ->assertSee('notificationclick');
});

it('writes VAPID keys to the env file without printing them, once', function () {
    $dir = sys_get_temp_dir().'/bukla-vapid-'.uniqid();
    mkdir($dir);
    file_put_contents("{$dir}/.env", "APP_NAME=Bukla\nVAPID_PUBLIC_KEY=\n");
    app()->useEnvironmentPath($dir);

    $this->artisan('bukla:vapid')->expectsOutputToContain('eklendi')->assertSuccessful();
    $env = file_get_contents("{$dir}/.env");
    preg_match('/^VAPID_PUBLIC_KEY=(.+)$/m', $env, $public);
    expect($public[1] ?? '')->toHaveLength(87)
        ->and($env)->toContain('APP_NAME=Bukla')->toMatch('/^VAPID_PRIVATE_KEY=.{43}$/m');

    // Keys already there: rotating them would cut every browser off, so it needs --force.
    $this->artisan('bukla:vapid')->assertFailed();
    expect(file_get_contents("{$dir}/.env"))->toBe($env);
});

it('shows only the current business in the bell', function () {
    Carbon::setTestNow('2027-01-04 06:00:00');
    [$a, , $offerA] = bookingFixture();
    [$b, , $offerB] = bookingFixture();
    $owner = memberOf($a, 'owner');
    $owner->tenants()->attach($b, ['role' => 'owner']);
    app(CurrentTenant::class)->run($a, fn () => $offerA->update(['name' => 'Saç kesimi A']));
    app(CurrentTenant::class)->run($b, fn () => $offerB->update(['name' => 'Cilt bakımı B']));

    bookAt($a, $offerA, '2027-01-05 08:00:00');
    bookAt($b, $offerB, '2027-01-05 08:00:00');
    bookAt($b, $offerB, '2027-01-05 09:00:00');
    expect($owner->notifications()->count())->toBe(3);

    $this->actingAs($owner);
    Filament\Facades\Filament::setCurrentPanel('esnaf');
    $bodies = function (Tenant $tenant) {
        Filament\Facades\Filament::setTenant($tenant);
        $bell = Livewire\Livewire::test(TenantDatabaseNotifications::class)->instance();

        return [$bell->getUnreadNotificationsCount(), $bell->getNotificationsQuery()->get()->map(fn ($n) => trim(explode(',', $n->data['body'])[1]))->all()];
    };

    expect($bodies($a))->toBe([1, ['Saç kesimi A']])
        ->and($bodies($b))->toBe([2, ['Cilt bakımı B', 'Cilt bakımı B']]);
});

it('prints new VAPID keys without a .env file (production: entered in Coolify)', function () {
    // Final review I5: the image has no .env, so keys are generated once and copied into the deploy settings.
    app()->useEnvironmentPath(sys_get_temp_dir().'/bukla-no-env-'.uniqid());

    $this->artisan('bukla:vapid --show')
        ->expectsOutputToContain('VAPID_PUBLIC_KEY=')
        ->expectsOutputToContain('VAPID_PRIVATE_KEY=')
        ->assertSuccessful();
});

it('sends panel notifications in the recipient\'s language', function () {
    [$tenant, $offer, $owner] = notifyFixture();
    $tenant->update(['locale' => 'en']); // the page (and the customer) are English, the owner's panel is Turkish

    bookAt($tenant, $offer, '2027-01-05 08:00:00');

    $data = $owner->notifications()->sole()->data;
    expect($data['title'])->toBe('Yeni randevu')
        ->and($data['body'])->toBe('Zeynep Kaya, '.$offer->name.', 5 Ocak 11.00');
});
