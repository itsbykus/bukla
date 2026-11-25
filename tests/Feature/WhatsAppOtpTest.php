<?php

use App\Customers\Otp\OtpSender;
use App\Customers\Otp\WhatsAppOtpSender;
use App\Customers\OtpThrottled;
use App\Customers\PhoneVerification;
use App\Livewire\BookingSheet;
use App\Tenancy\CurrentTenant;
use App\WhatsApp\WhatsAppGateway;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    config([
        'bukla.otp.driver' => 'whatsapp',
        'whatsapp.platform' => ['waba_id' => '900', 'phone_number_id' => '901', 'token' => 'platform-token'],
    ]);
    app()->forgetInstance(OtpSender::class);
    app()->forgetInstance(PhoneVerification::class);
});
afterEach(fn () => Carbon::setTestNow());

it('sends the code with the copy code button from the platform number', function () {
    app(PhoneVerification::class)->send('+905321234567', '10.0.0.1');

    $call = app(WhatsAppGateway::class)->callsTo('sendTemplate')[0];
    expect(app(OtpSender::class))->toBeInstanceOf(WhatsAppOtpSender::class)
        ->and($call)->toMatchArray(['phoneNumberId' => '901', 'token' => 'platform-token', 'to' => '+905321234567', 'template' => 'bukla_dogrulama_kodu', 'locale' => 'tr'])
        ->and($call['bodyParams'][0])->toMatch('/^\d{6}$/')
        ->and($call['otpButtonParam'])->toBe($call['bodyParams'][0]);
});

it('allows the whatsapp driver in production', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['whatsapp.driver' => 'cloud']); // the fake gateway itself is refused in production
    app()->forgetInstance(WhatsAppGateway::class);
    app()->forgetInstance(OtpSender::class);

    expect(app(OtpSender::class))->toBeInstanceOf(WhatsAppOtpSender::class);
});

it('tells the customer when the code could not be sent and keeps it counted', function () {
    [$tenant, , $offer] = bookingFixture();
    Carbon::setTestNow('2027-01-04 06:00:00');
    app(WhatsAppGateway::class)->failNext('sendTemplate', 131026);
    app(CurrentTenant::class)->clear();

    Livewire::test(BookingSheet::class, ['tenantId' => $tenant->id])
        ->call('openFor', $offer->id)->set('time', '10:00')->call('next')
        ->set('name', 'Zeynep Kaya')->set('phone', '0532 123 45 67')->call('book')
        ->assertSet('step', 'details')->assertSee(__('otp.unavailable'));

    // Security review: a failed send still counts, so failures stay bounded (per-phone limit is three).
    app(PhoneVerification::class)->send('+905321234567', '10.0.0.1');
    app(PhoneVerification::class)->send('+905321234567', '10.0.0.2');
    expect(fn () => app(PhoneVerification::class)->send('+905321234567', '10.0.0.3'))->toThrow(OtpThrottled::class);
});

it('creates the platform templates including the authentication one', function () {
    $this->artisan('bukla:whatsapp-platform-templates')->assertSuccessful()->expectsOutputToContain('bukla_dogrulama_kodu');

    $created = app(WhatsAppGateway::class)->callsTo('createTemplate');
    expect(array_column($created, 'name'))->toContain('bukla_dogrulama_kodu', 'bukla_randevu_onay')
        ->and(array_unique(array_column($created, 'wabaId')))->toBe(['900'])
        ->and(collect($created)->firstWhere('name', 'bukla_dogrulama_kodu')['category'])->toBe('AUTHENTICATION');
});

it('sends the code in the page language', function () {
    app()->setLocale('en'); // what ResolvePublicTenant does for an English page

    app(PhoneVerification::class)->send('+905321234567', '10.0.0.1');

    expect(app(WhatsAppGateway::class)->callsTo('sendTemplate')[0]['locale'])->toBe('en');
});
