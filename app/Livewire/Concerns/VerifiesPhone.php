<?php

namespace App\Livewire\Concerns;

use App\Customers\OtpThrottled;
use App\Customers\PhoneVerification;
use App\Support\PhoneNumber;
use App\WhatsApp\WhatsAppError;
use Livewire\Attributes\Locked;

/**
 * The phone code step shared by the booking sheet and "Randevularım". The component needs
 * public string $phone and public ?string $error. Every action that acts on the customer's
 * behalf must check phoneVerified() itself: skipping the step in the browser proves nothing.
 */
trait VerifiesPhone
{
    public string $code = '';

    #[Locked]
    public ?int $codeSentAt = null;

    /** Sends (or resends) the code; at most once a minute from this screen. */
    public function sendCode(PhoneVerification $verification): bool
    {
        $phone = PhoneNumber::normalize($this->verificationPhone());
        if ($phone === null) {
            return false;
        }
        if ($this->codeSentAt !== null && now()->getTimestamp() - $this->codeSentAt < $this->resendSeconds()) {
            return false;
        }

        try {
            $verification->send($phone, (string) request()->ip());
        } catch (OtpThrottled $e) {
            $this->error = __('otp.throttled', ['seconds' => $e->retryAfterSeconds]);

            return false;
        } catch (WhatsAppError $e) {
            report($e);
            $this->error = __('otp.unavailable');

            return false;
        }

        $this->codeSentAt = now()->getTimestamp();
        $this->code = '';
        $this->error = null;

        return true;
    }

    protected function confirmCode(PhoneVerification $verification): bool
    {
        $phone = PhoneNumber::normalize($this->verificationPhone());
        $ok = $phone !== null && preg_match('/^\d{4,8}$/', $this->code) === 1 && $verification->verify($phone, $this->code);
        $this->code = '';
        $this->error = $ok ? null : __('otp.wrong');

        return $ok;
    }

    protected function phoneVerified(): bool
    {
        $phone = PhoneNumber::normalize($this->verificationPhone());

        return $phone !== null && app(PhoneVerification::class)->isVerified($phone);
    }

    /** "+90 5•• ••• •• 67": enough to recognise, not to read off the screen. */
    public function maskedPhone(): string
    {
        $phone = (string) PhoneNumber::normalize($this->verificationPhone());

        return $phone === '' ? '' : substr($phone, 0, 3).' '.substr($phone, 3, 1).'•• ••• •• '.substr($phone, -2);
    }

    protected function resendSeconds(): int
    {
        return 60;
    }

    /** The phone being proven. A component may keep it out of its public state (Randevularım links). */
    protected function verificationPhone(): string
    {
        return $this->phone;
    }
}
