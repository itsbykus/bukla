<?php

namespace App\Customers;

use RuntimeException;

final class OtpThrottled extends RuntimeException
{
    public function __construct(public readonly int $retryAfterSeconds)
    {
        parent::__construct('Too many codes requested.');
    }
}
