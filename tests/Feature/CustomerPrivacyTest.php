<?php

use App\Booking\CustomerData;
use App\Customers\Privacy\AnonymizeCustomer;
use App\Customers\Privacy\CustomerHasOpenItems;
use App\Customers\Privacy\ExportCustomerData;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerMessage;
use App\Models\CustomerNote;
use App\Models\CustomerPackage;
use App\Models\DataRequest;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\NewAppointment;
use App\Tenancy\CurrentTenant;
use App\Tenancy\Rls;
use App\Tenancy\TenantScope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// now = Monday 2027-01-04 06:00 UTC (09.00 Istanbul).
beforeEach(fn () => Carbon::setTestNow('2027-01-04 06:00:00'));
afterEach(fn () => Carbon::setTestNow());

function inPrivacyTenant(Tenant $tenant, Closure $callback): mixed
{
    return app(CurrentTenant::class)->run($tenant, $callback);
}

/** A tenant whose customer +905321234567 has one appointment at $localStart (Istanbul), a paid order, a note and a message. */
function privacyFixture(string $localStart = '2026-12-20 11:00', string $status = 'completed'): array
{
    [$tenant, $staff, $offer] = bookingFixture();

    return inPrivacyTenant($tenant, function () use ($tenant, $staff, $offer, $localStart, $status) {
        $customer = Customer::factory()->create(['name' => 'Zeynep Kaya', 'phone' => '+905321234567', 'email' => 'zeynep@example.com']);
        $start = CarbonImmutable::parse($localStart, 'Europe/Istanbul')->utc();
        $appointment = Appointment::factory()->create([
            'staff_member_id' => $staff->id, 'offer_id' => $offer->id, 'customer_id' => $customer->id, 'booked_name' => 'Zeynep K.',
            'notes' => 'Kapıda ara', 'starts_at' => $start, 'ends_at' => $start->addMinutes(30), 'blocked_until' => $start->addMinutes(30), 'status' => $status,
        ]);
        $order = Order::factory()->create([
            'offer_id' => $offer->id, 'customer_id' => $customer->id, 'appointment_id' => $appointment->id, 'status' => 'paid', 'paid_at' => now()->subDays(20),
            'amount_minor' => 40000, 'total_minor' => 40000, 'commission_minor' => 3200, 'to_tenant_minor' => 36800, 'consent_ip' => '10.0.0.1',
        ]);
        CustomerNote::create(['customer_id' => $customer->id, 'body' => 'Gizli not']);
        CustomerMessage::factory()->create(['customer_id' => $customer->id, 'appointment_id' => $appointment->id]);

        return [$tenant, $customer, $appointment, $order];
    });
}

it('exports only this tenant\'s records for the customer', function () {
    [$a, $customerA] = privacyFixture('2026-12-20 11:00');
    [$b] = privacyFixture('2026-12-21 15:00');

    $data = inPrivacyTenant($a, fn () => app(ExportCustomerData::class)->handle($customerA));

    expect($data['customer'])->toMatchArray(['name' => 'Zeynep Kaya', 'phone' => '+905321234567', 'email' => 'zeynep@example.com'])
        ->and($data['appointments'])->toHaveCount(1)
        ->and($data['appointments'][0]['starts_at'])->toBe('2026-12-20 11:00')
        // The customer reads this file: labels in their language, not codes (Faz 8 browser check).
        ->and($data['appointments'][0]['status'])->toBe(__('appointments.statuses.completed'))
        ->and($data['orders'])->toHaveCount(1)
        ->and($data['orders'][0]['amount'])->toBe('₺400')
        ->and($data['orders'][0]['status'])->toBe(__('earnings.statuses.paid'))
        ->and($data['messages'])->toHaveCount(1)
        ->and($data['messages'][0]['kind'])->toBe(__('whatsapp.subjects.confirmation'))
        ->and($data['notes_count'])->toBe(1)
        ->and(json_encode($data, JSON_UNESCAPED_UNICODE))->not->toContain('Gizli not')->not->toContain('21 15:00');
});

it('anonymizes only this tenant\'s customer and keeps order amounts', function () {
    [$a, $customerA, $appointment, $order] = privacyFixture();
    [$b, $customerB] = privacyFixture();
    $owner = User::factory()->create();
    $this->actingAs($owner);

    inPrivacyTenant($a, fn () => app(AnonymizeCustomer::class)->handle($customerA, $owner));

    inPrivacyTenant($a, function () use ($customerA, $appointment, $order) {
        $erased = $customerA->fresh();
        expect($erased->name)->toBe(__('kvkk.erased_name'))
            ->and($erased->phone)->toBe("silindi-{$erased->id}")
            ->and($erased->email)->toBeNull()
            ->and(CustomerNote::count())->toBe(0)
            ->and(CustomerMessage::count())->toBe(0)
            ->and($appointment->fresh()->booked_name)->toBeNull()
            ->and($appointment->fresh()->notes)->toBeNull()
            ->and($order->fresh()->amount_minor)->toBe(40000)
            ->and($order->fresh()->consent_ip)->toBe('10.0.0.1'); // proof of the agreement, kept with the order
    });
    inPrivacyTenant($b, function () use ($customerB) {
        expect($customerB->fresh()->name)->toBe('Zeynep Kaya')
            ->and(CustomerNote::count())->toBe(1)
            ->and(CustomerMessage::count())->toBe(1);
    });
    expect(AuditLog::query()->where('action', 'customer.erased')->where('subject_id', (string) $customerA->id)->exists())->toBeTrue();
});

it('refuses while the customer has a future appointment', function () {
    [$tenant, $customer] = privacyFixture('2027-01-06 11:00', 'confirmed');

    try {
        inPrivacyTenant($tenant, fn () => app(AnonymizeCustomer::class)->handle($customer, null));
        $this->fail('expected CustomerHasOpenItems');
    } catch (CustomerHasOpenItems $e) {
        expect($e->reasons())->toBe(['future_appointments']);
    }
    expect(inPrivacyTenant($tenant, fn () => $customer->fresh()->name))->toBe('Zeynep Kaya');
});

it('refuses while the customer has sessions left', function () {
    [$tenant, $customer] = privacyFixture();
    inPrivacyTenant($tenant, function () use ($customer) {
        $package = Offer::factory()->package()->create();
        CustomerPackage::factory()->create(['customer_id' => $customer->id, 'offer_id' => $package->id, 'sessions_total' => 5, 'sessions_used' => 2]);
    });

    expect(fn () => inPrivacyTenant($tenant, fn () => app(AnonymizeCustomer::class)->handle($customer, null)))
        ->toThrow(fn (CustomerHasOpenItems $e) => expect($e->reasons())->toBe(['active_package']));
});

it('lets the same phone book again after erasure', function () {
    [$tenant, $customer] = privacyFixture();
    inPrivacyTenant($tenant, fn () => app(AnonymizeCustomer::class)->handle($customer, null));

    $again = inPrivacyTenant($tenant, fn () => Customer::remember(new CustomerData('Zeynep Kaya', '+905321234567')));

    expect($again->id)->not->toBe($customer->id);
});

it('marks the request done', function () {
    [$tenant, $customer] = privacyFixture();
    $request = inPrivacyTenant($tenant, fn () => DataRequest::create(['customer_id' => $customer->id, 'type' => 'erase', 'requested_at' => now()]));

    Carbon::setTestNow(now()->addDays(29));
    expect($request->isOverdue())->toBeFalse();
    Carbon::setTestNow(now()->addDays(2));
    expect($request->isOverdue())->toBeTrue()
        ->and(Rls::bypass(fn () => DataRequest::query()->withoutGlobalScope(TenantScope::class)->overdue()->pluck('id')->all()))->toBe([$request->id]);

    inPrivacyTenant($tenant, fn () => app(AnonymizeCustomer::class)->handle($customer, null));

    $done = inPrivacyTenant($tenant, fn () => $request->fresh());
    expect($done->status)->toBe('done')->and($done->resolved_at)->not->toBeNull()->and($done->isOverdue())->toBeFalse();
});

it('prunes old messages and notifications', function () {
    [$tenant, $customer] = privacyFixture();
    [$old, $recent] = inPrivacyTenant($tenant, fn () => [
        CustomerMessage::factory()->create(['customer_id' => $customer->id, 'created_at' => now()->subMonths(25)]),
        CustomerMessage::factory()->create(['customer_id' => $customer->id, 'created_at' => now()->subMonths(23)]),
    ]);
    $user = User::factory()->create();
    foreach ([13 => 'old', 11 => 'new'] as $months => $id) {
        DB::table('notifications')->insert(['id' => Str::uuid(), 'type' => 'x', 'notifiable_type' => 'user', 'notifiable_id' => $user->id,
            'data' => json_encode(['tag' => $id]), 'created_at' => now()->subMonths($months), 'updated_at' => now()->subMonths($months)]);
    }

    app(CurrentTenant::class)->clear(); // the scheduler runs with no tenant
    $this->artisan('bukla:prune')->assertSuccessful();

    inPrivacyTenant($tenant, function () use ($old, $recent) {
        expect(CustomerMessage::query()->whereKey($old->id)->exists())->toBeFalse()
            ->and(CustomerMessage::query()->whereKey($recent->id)->exists())->toBeTrue();
    });
    expect(DB::table('notifications')->pluck('data')->map(fn ($d) => json_decode($d, true)['tag'])->all())->toBe(['new']);
});

// Final review I-4: the owner's bell keeps "Zeynep Kaya, …" for 12 months unless erasure removes it.
it('deletes panel notifications that name the erased customer', function () {
    [$tenant, $customer, $appointment] = privacyFixture();
    [$other, $otherCustomer, $otherAppointment] = privacyFixture();
    $owner = User::factory()->create();
    $owner->notify(new NewAppointment($appointment->id, $tenant->id));
    $owner->notify(new NewAppointment($otherAppointment->id, $other->id));
    expect($owner->notifications()->count())->toBe(2);

    inPrivacyTenant($tenant, fn () => app(AnonymizeCustomer::class)->handle($customer, null));

    expect($owner->notifications()->count())->toBe(1)
        ->and($owner->notifications()->sole()->data['tenant_id'])->toBe($other->id);
});

// Faz 10: the booking assistant's conversation is personal data too (kept by phone).
it('erases the assistant conversation of an erased customer', function () {
    [$tenant, $customer] = privacyFixture();
    inPrivacyTenant($tenant, function () {
        foreach (['+905321234567', '+905339999999'] as $phone) {
            $conversation = AiConversation::create(['phone' => $phone]);
            AiMessage::create(['ai_conversation_id' => $conversation->id, 'role' => 'customer', 'body' => 'Yarın boş musunuz?']);
        }
    });

    inPrivacyTenant($tenant, fn () => app(AnonymizeCustomer::class)->handle($customer, null));

    inPrivacyTenant($tenant, fn () => expect(AiConversation::query()->pluck('phone')->all())->toBe(['+905339999999'])
        ->and(AiMessage::count())->toBe(1));
});

it('prunes assistant messages past retention', function () {
    [$tenant] = privacyFixture();
    [$old, $recent] = inPrivacyTenant($tenant, function () {
        $conversation = AiConversation::create(['phone' => '+905321234567']);

        $old = AiMessage::create(['ai_conversation_id' => $conversation->id, 'role' => 'customer', 'body' => 'eski']);
        $old->forceFill(['created_at' => now()->subMonths(25)])->save();

        return [$old, AiMessage::create(['ai_conversation_id' => $conversation->id, 'role' => 'customer', 'body' => 'yeni'])];
    });

    app(CurrentTenant::class)->clear();
    $this->artisan('bukla:prune')->assertSuccessful();

    inPrivacyTenant($tenant, fn () => expect(AiMessage::query()->pluck('body')->all())->toBe(['yeni']));
});

it('prunes assistant conversations left without messages', function () {
    [$tenant] = privacyFixture();
    inPrivacyTenant($tenant, function () {
        $old = fn (string $phone) => tap(AiConversation::create(['phone' => $phone]))->forceFill(['updated_at' => now()->subMonths(25)])->saveQuietly();
        $old('+905320000001'); // old, empty: goes
        $old('+905320000002'); // old, still has a message: stays
        AiMessage::create(['ai_conversation_id' => AiConversation::query()->where('phone', '+905320000002')->value('id'), 'role' => 'customer', 'body' => 'yeni']);
        AiConversation::create(['phone' => '+905320000003']); // new, empty: stays

    });

    app(CurrentTenant::class)->clear();
    $this->artisan('bukla:prune')->assertSuccessful();

    inPrivacyTenant($tenant, fn () => expect(AiConversation::query()->orderBy('phone')->pluck('phone')->all())->toBe(['+905320000002', '+905320000003']));
});
