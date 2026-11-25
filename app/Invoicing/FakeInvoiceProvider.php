<?php

namespace App\Invoicing;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** Local development and tests: answers at once, records calls, fails on request. */
final class FakeInvoiceProvider implements InvoiceProvider
{
    public const COMPANY_ID = '115';

    public const COMPANY_NAME = 'Deneme Şirketi';

    /** @var array<string, list<array<string, mixed>>> */
    private array $calls = [];

    /** @var array<string, InvoiceError> */
    private array $failures = [];

    public function failNext(string $method, InvoiceError $error): void
    {
        $this->failures[$method] = $error;
    }

    /** @return list<array<string, mixed>> */
    public function callsTo(string $method): array
    {
        return $this->calls[$method] ?? [];
    }

    public function authUrl(string $state, string $codeChallenge): string
    {
        return route('parasut.callback', ['code' => 'fake-code', 'state' => $state]); // "consent" at once
    }

    public function exchangeCode(string $code, string $codeVerifier): Tokens
    {
        $this->record(__FUNCTION__, compact('code', 'codeVerifier'));

        return $this->tokens();
    }

    public function refresh(string $refreshToken): Tokens
    {
        $this->record(__FUNCTION__, compact('refreshToken'));

        return $this->tokens();
    }

    public function companies(string $accessToken): array
    {
        $this->record(__FUNCTION__, compact('accessToken'));

        return [['id' => self::COMPANY_ID, 'name' => self::COMPANY_NAME]];
    }

    private function tokens(): Tokens
    {
        return new Tokens('fake-access-'.Str::random(8), 'fake-refresh-'.Str::random(8), CarbonImmutable::now()->addMinutes(5));
    }

    private function record(string $method, array $args): void
    {
        if (isset($this->failures[$method])) {
            $error = $this->failures[$method];
            unset($this->failures[$method]);

            throw $error;
        }
        $this->calls[$method][] = $args;
    }
}
