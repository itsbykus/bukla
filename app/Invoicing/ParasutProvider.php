<?php

namespace App\Invoicing;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Paraşüt API v4 over HTTP (devhub.parasut.com, read 2026-11-25): Keycloak OAuth 2.0 with PKCE and
 * offline_access, JSON:API under /v4/{company_id}. Not yet tried against Paraşüt (no client yet):
 * see PROGRESS.md for what to check on staging.
 */
final class ParasutProvider implements InvoiceProvider
{
    public function authUrl(string $state, string $codeChallenge): string
    {
        return config('invoicing.parasut.auth_url').'?'.http_build_query([
            'client_id' => config('invoicing.parasut.client_id'),
            'redirect_uri' => route('parasut.callback'),
            'response_type' => 'code',
            'scope' => 'openid offline_access',
            'state' => $state,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ]);
    }

    public function exchangeCode(string $code, string $codeVerifier): Tokens
    {
        return $this->token(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => route('parasut.callback'), 'code_verifier' => $codeVerifier]);
    }

    public function refresh(string $refreshToken): Tokens
    {
        return $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken]);
    }

    public function companies(string $accessToken): array
    {
        $body = $this->check($this->api($accessToken)->get(config('invoicing.parasut.api_url').'/me?include=companies'))->json();
        $names = collect($body['included'] ?? [])->where('type', 'companies')
            ->filter(fn (array $c) => ($c['attributes']['is_active'] ?? true) !== false)
            ->mapWithKeys(fn (array $c) => [(string) $c['id'] => (string) ($c['attributes']['name'] ?? '')]);

        return collect($body['data']['relationships']['companies']['data'] ?? [])
            ->map(fn (array $c) => (string) $c['id'])->filter(fn (string $id) => $names->has($id))
            ->map(fn (string $id) => ['id' => $id, 'name' => $names[$id]])->values()->all();
    }

    /** @param array<string, string> $fields */
    private function token(array $fields): Tokens
    {
        try {
            $response = Http::asForm()->timeout(20)->post((string) config('invoicing.parasut.token_url'), $fields + [
                'client_id' => config('invoicing.parasut.client_id'),
                'client_secret' => config('invoicing.parasut.client_secret'),
            ]);
        } catch (ConnectionException $e) {
            throw new InvoiceError('Paraşüt unreachable: '.$e->getMessage(), 'network', retryable: true);
        }
        $body = (array) $response->json();
        if (($body['error'] ?? null) === 'invalid_grant') {
            throw new InvoiceError('Paraşüt: '.($body['error_description'] ?? 'invalid_grant'), 'invalid_grant', disconnects: true);
        }
        if ($response->failed() || blank($body['access_token'] ?? null) || blank($body['refresh_token'] ?? null)) {
            throw new InvoiceError('Paraşüt token: '.($body['error'] ?? $response->status()), 'token', retryable: $response->serverError());
        }

        return new Tokens((string) $body['access_token'], (string) $body['refresh_token'], CarbonImmutable::now()->addSeconds((int) ($body['expires_in'] ?? 300)));
    }

    private function api(string $accessToken): PendingRequest
    {
        return Http::withToken($accessToken)->acceptJson()->timeout(30);
    }

    private function check(Response $response): Response
    {
        if ($response->successful()) {
            return $response;
        }
        $detail = collect($response->json('errors') ?? [])->map(fn ($e) => is_array($e) ? ($e['detail'] ?? $e['title'] ?? '') : (string) $e)->filter()->implode(' ');

        throw new InvoiceError('Paraşüt '.$response->status().': '.mb_substr($detail, 0, 300), 'http_'.$response->status(),
            disconnects: $response->status() === 401, retryable: in_array($response->status(), [429, 500, 502, 503, 504], true));
    }
}
