<?php

use App\Enums\AppointmentStatus;
use App\Enums\PaymentMode;
use App\Enums\PayoutProfileStatus;
use App\Enums\SubMerchantType;
use App\Models\Appointment;
use App\Models\Order;
use App\Models\PayoutProfile;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    [$this->tenant, $this->staff, $this->offer, $this->customer] = bookingFixture();
    app(CurrentTenant::class)->set($this->tenant);
});

it('computes the amount due now for each payment mode', function () {
    $offer = $this->offer;
    $offer->price_minor = 45000;

    $offer->payment_mode = PaymentMode::Full;
    expect($offer->amountDueNow()->amount)->toBe(45000);

    $offer->payment_mode = PaymentMode::Deposit;
    $offer->deposit_minor = 15000;
    expect($offer->amountDueNow()->amount)->toBe(15000);

    $offer->deposit_minor = null;
    $offer->deposit_bps = 2000;
    expect($offer->amountDueNow()->amount)->toBe(9000);

    $offer->payment_mode = PaymentMode::Unpaid;
    expect($offer->amountDueNow()->isZero())->toBeTrue();
});

it('requires exactly one deposit rule for deposit services', function (array $attributes) {
    $this->offer->forceFill(['price_minor' => 45000, 'payment_mode' => 'deposit'] + $attributes);

    expect(fn () => DB::transaction(fn () => $this->offer->save()))->toThrow(QueryException::class);
})->with([
    'both' => [['deposit_minor' => 15000, 'deposit_bps' => 2000]],
    'none' => [['deposit_minor' => null, 'deposit_bps' => null]],
    'deposit not below price' => [['deposit_minor' => 45000, 'deposit_bps' => null]],
    'percent too low' => [['deposit_minor' => null, 'deposit_bps' => 50]],
    'percent too high' => [['deposit_minor' => null, 'deposit_bps' => 9950]],
]);

it('accepts a valid fixed or percentage deposit', function () {
    $this->offer->forceFill(['price_minor' => 45000, 'payment_mode' => 'deposit', 'deposit_minor' => 15000])->save();
    $this->offer->forceFill(['deposit_minor' => null, 'deposit_bps' => 2000])->save();

    expect($this->offer->fresh()->deposit_bps)->toBe(2000);
});

it('ties a pending payment appointment to a hold and nothing else', function () {
    $base = [
        'staff_member_id' => $this->staff->id, 'offer_id' => $this->offer->id, 'customer_id' => $this->customer->id,
        'starts_at' => '2027-01-04 07:00:00', 'ends_at' => '2027-01-04 07:30:00', 'blocked_until' => '2027-01-04 07:30:00',
    ];

    expect(fn () => DB::transaction(fn () => Appointment::factory()->create($base + ['status' => AppointmentStatus::PendingPayment, 'hold_expires_at' => null])))
        ->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => Appointment::factory()->create($base + ['status' => AppointmentStatus::Confirmed, 'hold_expires_at' => Carbon::now()])))
        ->toThrow(QueryException::class);

    $held = Appointment::factory()->create($base + ['status' => AppointmentStatus::PendingPayment, 'hold_expires_at' => Carbon::now()->addMinutes(10)]);
    expect($held->hold_expires_at)->not->toBeNull();
});

it('stores payout identity numbers encrypted', function () {
    $profile = PayoutProfile::factory()->create(['identity_number' => '10000000146', 'iban' => 'TR330006100519786457841326']);

    $raw = DB::table('payout_profiles')->where('tenant_id', $this->tenant->id)->first();
    expect($raw->identity_number)->not->toContain('10000000146')
        ->and($raw->iban)->not->toContain('TR33')
        ->and($profile->fresh()->identity_number)->toBe('10000000146')
        ->and($profile->fresh()->type)->toBe(SubMerchantType::Personal)
        ->and($profile->fresh()->status)->toBe(PayoutProfileStatus::Draft);
});

it('keeps one payout profile per tenant', function () {
    PayoutProfile::factory()->create();

    expect(fn () => DB::transaction(fn () => PayoutProfile::factory()->create()))->toThrow(UniqueConstraintViolationException::class);
});

it('keeps provider tokens unique and links an order to its appointment', function () {
    $appointment = Appointment::factory()->create([
        'staff_member_id' => $this->staff->id, 'offer_id' => $this->offer->id, 'customer_id' => $this->customer->id,
        'starts_at' => '2027-01-04 07:00:00', 'ends_at' => '2027-01-04 07:30:00', 'blocked_until' => '2027-01-04 07:30:00',
    ]);
    $order = Order::factory()->create(['appointment_id' => $appointment->id, 'offer_id' => $this->offer->id, 'customer_id' => $this->customer->id, 'provider_token' => 'tok-1']);

    expect($appointment->order->is($order))->toBeTrue()
        ->and($order->amount()->amount)->toBe($order->amount_minor)
        ->and(fn () => DB::transaction(fn () => Order::factory()->create(['offer_id' => $this->offer->id, 'customer_id' => $this->customer->id, 'provider_token' => 'tok-1'])))
        ->toThrow(UniqueConstraintViolationException::class);
});
