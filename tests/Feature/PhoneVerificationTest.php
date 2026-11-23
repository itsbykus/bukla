<?php

use App\Customers\Otp\ArrayOtpSender;
use App\Customers\Otp\OtpSender;
use App\Customers\OtpThrottled;
use App\Customers\PhoneVerification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Route;

const OTP_TEST_PHONE = '+905321234567';

function otp(): PhoneVerification
{
    return app(PhoneVerification::class);
}

function sentCode(string $phone = OTP_TEST_PHONE): ?string
{
    return app(OtpSender::class)->lastCodeFor($phone);
}

it('sends a six digit code through the bound sender', function () {
    otp()->send(OTP_TEST_PHONE, '10.0.0.1');

    $sender = app(OtpSender::class);
    expect($sender)->toBeInstanceOf(ArrayOtpSender::class)
        ->and($sender->sent)->toHaveCount(1)
        ->and(sentCode())->toMatch('/^\d{6}$/')
        ->and(json_encode(Cache::get('otp:'.OTP_TEST_PHONE)))->not->toContain(sentCode());
});

it('verifies the right code once', function () {
    otp()->send(OTP_TEST_PHONE, '10.0.0.1');
    $code = sentCode();

    expect(otp()->verify(OTP_TEST_PHONE, $code))->toBeTrue()
        ->and(otp()->verify(OTP_TEST_PHONE, $code))->toBeFalse();
});

it('expires the code after five minutes', function () {
    otp()->send(OTP_TEST_PHONE, '10.0.0.1');
    $code = sentCode();
    $this->travel(6)->minutes();

    expect(otp()->verify(OTP_TEST_PHONE, $code))->toBeFalse();
});

it('burns the code after five wrong attempts', function () {
    otp()->send(OTP_TEST_PHONE, '10.0.0.1');
    $code = sentCode();
    $wrong = $code === '000000' ? '111111' : '000000';

    foreach (range(1, 5) as $i) {
        expect(otp()->verify(OTP_TEST_PHONE, $wrong))->toBeFalse();
    }

    expect(otp()->verify(OTP_TEST_PHONE, $code))->toBeFalse();
});

it('throttles sending per phone and per ip', function () {
    foreach (range(1, 3) as $i) {
        otp()->send(OTP_TEST_PHONE, "10.0.0.{$i}");
    }
    expect(fn () => otp()->send(OTP_TEST_PHONE, '10.0.0.9'))->toThrow(OtpThrottled::class);

    foreach (range(10, 19) as $i) {
        otp()->send("+9053212345{$i}", '10.0.1.1');
    }
    expect(fn () => otp()->send('+905321234599', '10.0.1.1'))->toThrow(OtpThrottled::class);
});

it('remembers a verified phone on this device for 30 days', function () {
    otp()->send(OTP_TEST_PHONE, '10.0.0.1');
    otp()->verify(OTP_TEST_PHONE, sentCode());

    $cookie = Cookie::queued(PhoneVerification::COOKIE);
    expect($cookie)->not->toBeNull()
        ->and($cookie->getExpiresTime())->toBeGreaterThan(now()->addDays(29)->getTimestamp());

    // The next request from the same device carries the cookie.
    app()->forgetInstance(PhoneVerification::class);
    request()->cookies->set(PhoneVerification::COOKIE, $cookie->getValue());
    expect(otp()->isVerified(OTP_TEST_PHONE))->toBeTrue()
        ->and(otp()->isVerified('+905329999999'))->toBeFalse();

    $this->travel(31)->days();
    expect(otp()->isVerified(OTP_TEST_PHONE))->toBeFalse();
});

it('refuses test drivers in production', function (string $driver) {
    app()->detectEnvironment(fn () => 'production');
    config(['bukla.otp.driver' => $driver]);
    app()->forgetInstance(OtpSender::class);

    expect(fn () => app(OtpSender::class))->toThrow(InvalidArgumentException::class);
})->with(['log', 'array', 'nope']);

// Security review: a new code must not reset the guessing budget.
it('stops guessing for an hour after ten wrong codes, whatever new codes are sent', function () {
    $wrongFor = fn () => sentCode() === '000000' ? '111111' : '000000';

    otp()->send(OTP_TEST_PHONE, '10.0.0.1');
    foreach (range(1, 5) as $i) {
        otp()->verify(OTP_TEST_PHONE, $wrongFor());
    }
    $this->travel(11)->minutes(); // past the per-phone send window
    otp()->send(OTP_TEST_PHONE, '10.0.0.2');
    foreach (range(1, 5) as $i) {
        otp()->verify(OTP_TEST_PHONE, $wrongFor());
    }
    $this->travel(11)->minutes();

    expect(fn () => otp()->send(OTP_TEST_PHONE, '10.0.0.3'))->toThrow(OtpThrottled::class);
    $this->travel(1)->hours();
    otp()->send(OTP_TEST_PHONE, '10.0.0.3');
    expect(otp()->verify(OTP_TEST_PHONE, sentCode()))->toBeTrue();
});

it('fails closed when the attempt counter is gone', function () {
    otp()->send(OTP_TEST_PHONE, '10.0.0.1');
    Cache::forget('otp:'.OTP_TEST_PHONE.':tries');

    expect(otp()->verify(OTP_TEST_PHONE, sentCode()))->toBeFalse();
});

it('caps wrong codes at thirty a day even across hourly windows', function () {
    $wrongFor = fn () => sentCode() === '000000' ? '111111' : '000000';
    foreach (range(1, 3) as $hour) {
        foreach (range(1, 2) as $round) {
            otp()->send(OTP_TEST_PHONE, "10.0.{$hour}.{$round}");
            foreach (range(1, 5) as $i) {
                otp()->verify(OTP_TEST_PHONE, $wrongFor());
            }
            $this->travel(11)->minutes();
        }
        $this->travel(1)->hours();
    }

    expect(fn () => otp()->send(OTP_TEST_PHONE, '10.0.9.9'))->toThrow(OtpThrottled::class);
});

// Review 1: behind the Coolify proxy, the customer's IP and https come from the forwarded headers.
it('reads the client ip and scheme from the proxy headers', function () {
    Route::get('/_proxy-probe', fn () => request()->ip().' '.request()->getScheme());

    $this->get('/_proxy-probe', ['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Proto' => 'https'])
        ->assertSeeText('203.0.113.7 https');
});

// Security review: a client on the public internet cannot fake its IP with forwarded headers.
it('ignores forwarded headers from a public address', function () {
    Route::get('/_proxy-probe', fn () => request()->ip());

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])
        ->get('/_proxy-probe', ['X-Forwarded-For' => '203.0.113.7'])
        ->assertSeeText('198.51.100.9');
});
