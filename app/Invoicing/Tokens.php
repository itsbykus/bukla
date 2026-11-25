<?php

namespace App\Invoicing;

use Carbon\CarbonImmutable;

final readonly class Tokens
{
    public function __construct(
        public string $accessToken,
        public string $refreshToken,
        public CarbonImmutable $expiresAt,
    ) {}
}
