<?php

namespace App\Customers\Otp;

use Illuminate\Support\Facades\Log;

/** Local development only: the code is written to the log (refused in production). */
final class LogOtpSender implements OtpSender
{
    public function send(string $phone, string $code): void
    {
        Log::info('otp', ['phone' => $phone, 'code' => $code]);
    }
}
