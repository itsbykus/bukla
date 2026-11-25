<?php

namespace App\Invoicing;

/**
 * E-arşiv invoices in the tenant's name through the tenant's own account at an integrator (Faz 10).
 * Paraşüt is the first driver. Every method may throw InvoiceError.
 */
interface InvoiceProvider
{
    /** Where the tenant grants access (OAuth authorization code + PKCE S256). */
    public function authUrl(string $state, string $codeChallenge): string;

    public function exchangeCode(string $code, string $codeVerifier): Tokens;

    /** The refresh token rotates: keep the one returned. invalid_grant → InvoiceError(disconnects: true). */
    public function refresh(string $refreshToken): Tokens;

    /** @return list<array{id: string, name: string}> the signed-in user's active companies */
    public function companies(string $accessToken): array;
}
