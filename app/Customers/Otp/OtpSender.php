<?php

namespace App\Customers\Otp;

/** Delivers a one-time code to a phone (E.164). WhatsApp driver comes in Faz 5. */
interface OtpSender
{
    public function send(string $phone, string $code): void;
}
