<?php

namespace App\Customers;

use App\Customers\Otp\OtpSender;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Customer phone verification (spec §7 step 3): a short-lived one-time code, kept only as a
 * hash, then the phone is remembered on this device in an encrypted cookie. Platform-wide,
 * not per tenant: the code comes from the platform's own number.
 */
final class PhoneVerification
{
    public const COOKIE = 'bukla_phones';

    private const KEEP_PHONES = 5;

    /** @var array<string, true> phones verified during this request */
    private array $verifiedNow = [];

    public function __construct(private readonly OtpSender $sender) {}

    public function send(string $phone, string $ip): void
    {
        $limits = [
            $this->failuresKey($phone) => config('bukla.otp.failures_per_phone'),
            "otp-send:phone:{$phone}" => config('bukla.otp.sends_per_phone'),
            "otp-send:ip:{$ip}" => config('bukla.otp.sends_per_ip'),
        ];
        foreach ($limits as $key => $limit) {
            if (RateLimiter::tooManyAttempts($key, $limit['max'])) {
                throw new OtpThrottled(RateLimiter::availableIn($key));
            }
        }
        unset($limits[$this->failuresKey($phone)]); // only wrong codes count there
        foreach ($limits as $key => $limit) {
            RateLimiter::hit($key, $limit['decay_seconds']);
        }

        $length = (int) config('bukla.otp.length');
        $code = str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);
        $ttl = now()->addMinutes((int) config('bukla.otp.ttl_minutes'));

        // A new code replaces the old one and resets its attempt count.
        Cache::put($this->key($phone), ['hash' => $this->hash($code)], $ttl);
        Cache::put($this->key($phone).':tries', 0, $ttl);

        $this->sender->send($phone, $code);
    }

    public function verify(string $phone, string $code): bool
    {
        $challenge = Cache::get($this->key($phone));
        $failures = config('bukla.otp.failures_per_phone');
        // Fail closed: no challenge, no counter, or too many wrong codes today (a new code does not reset this).
        if (! is_array($challenge) || ! Cache::has($this->key($phone).':tries')
            || RateLimiter::tooManyAttempts($this->failuresKey($phone), $failures['max'])) {
            return false;
        }

        // increment is atomic, so parallel guesses still count against the same limit.
        $tries = (int) Cache::increment($this->key($phone).':tries');
        if ($tries < 1 || $tries > (int) config('bukla.otp.max_attempts') || ! hash_equals($challenge['hash'], $this->hash($code))) {
            if (RateLimiter::hit($this->failuresKey($phone), $failures['decay_seconds']) === $failures['max']) {
                Log::warning('otp.failures_limit', ['phone' => substr($phone, 0, 5).'…'.substr($phone, -2)]);
            }
            if ($tries >= (int) config('bukla.otp.max_attempts')) {
                $this->forget($phone);
            }

            return false;
        }

        $this->forget($phone);
        $this->remember($phone);

        return true;
    }

    public function isVerified(string $phone): bool
    {
        return isset($this->verifiedNow[$phone]) || ($this->rememberedPhones()[$phone] ?? 0) > now()->getTimestamp();
    }

    private function remember(string $phone): void
    {
        $this->verifiedNow[$phone] = true;

        $days = (int) config('bukla.otp.remember_days');
        $phones = $this->rememberedPhones();
        $phones[$phone] = now()->addDays($days)->getTimestamp();
        arsort($phones);
        $phones = array_slice($phones, 0, self::KEEP_PHONES, true);

        Cookie::queue(self::COOKIE, json_encode($phones), $days * 24 * 60);
    }

    /** @return array<string, int> phone => expiry (unix), only the ones still valid */
    private function rememberedPhones(): array
    {
        $decoded = json_decode((string) request()->cookie(self::COOKIE), true);
        if (! is_array($decoded)) {
            return [];
        }
        $now = now()->getTimestamp();

        return array_filter($decoded, fn ($expires, $phone) => is_string($phone) && is_int($expires) && $expires > $now, ARRAY_FILTER_USE_BOTH);
    }

    private function forget(string $phone): void
    {
        Cache::forget($this->key($phone));
        Cache::forget($this->key($phone).':tries');
    }

    private function failuresKey(string $phone): string
    {
        return "otp-verify-failures:{$phone}";
    }

    private function key(string $phone): string
    {
        return "otp:{$phone}";
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
