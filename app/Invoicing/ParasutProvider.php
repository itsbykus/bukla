<?php

namespace App\Invoicing;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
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
        $body = $this->check($this->send($accessToken, 'get', '/me?include=companies'))->json();
        $names = collect($body['included'] ?? [])->where('type', 'companies')
            ->filter(fn (array $c) => ($c['attributes']['is_active'] ?? true) !== false)
            ->mapWithKeys(fn (array $c) => [(string) $c['id'] => (string) ($c['attributes']['name'] ?? '')]);

        return collect($body['data']['relationships']['companies']['data'] ?? [])
            ->map(fn (array $c) => (string) $c['id'])->filter(fn (string $id) => $names->has($id))
            ->map(fn (string $id) => ['id' => $id, 'name' => $names[$id]])->values()->all();
    }

    public function createContact(string $accessToken, string $companyId, InvoiceDraft $draft): string
    {
        return $this->id($this->post($accessToken, "/{$companyId}/contacts", ['data' => ['type' => 'contacts', 'attributes' => array_filter([
            'name' => $draft->contactName,
            'account_type' => 'customer',
            'contact_type' => 'person',
            'tax_number' => config('invoicing.final_consumer_tax_number'),
            'email' => $draft->contactEmail,
            'phone' => $draft->contactPhone,
        ], fn ($v) => $v !== null)]]));
    }

    public function createSalesInvoice(string $accessToken, string $companyId, string $contactRef, InvoiceDraft $draft): string
    {
        $response = $this->send($accessToken, 'post', "/{$companyId}/sales_invoices", ['data' => [
            'type' => 'sales_invoices',
            'attributes' => ['item_type' => 'invoice', 'description' => $draft->description, 'issue_date' => $draft->issueDate, 'currency' => 'TRL'],
            'relationships' => [
                'contact' => ['data' => ['type' => 'contacts', 'id' => $contactRef]],
                'details' => ['data' => [['type' => 'sales_invoice_details', 'attributes' => [
                    'quantity' => 1, 'unit_price' => $draft->netUnitPrice, 'vat_rate' => $draft->vatRate, 'description' => $draft->lineDescription,
                ]]]],
                'external_reference_key' => ['data' => ['type' => 'external_reference_keys', 'attributes' => ['key' => $draft->externalKey]]],
            ],
        ]]);
        // The external key was used before (a retry after a lost answer): that invoice is ours.
        $existing = $response->json('meta.sales_invoice_id') ?? $response->json('errors.0.meta.sales_invoice_id');
        if ($response->status() === 422 && $existing !== null) {
            return (string) $existing;
        }

        return $this->id($this->check($response));
    }

    public function startEArchive(string $accessToken, string $companyId, string $salesInvoiceRef, InvoiceDraft $draft): string
    {
        return $this->id($this->post($accessToken, "/{$companyId}/e_archives", ['data' => [
            'type' => 'e_archives',
            'attributes' => ['internet_sale' => [
                'url' => $draft->saleUrl, 'payment_type' => 'KREDIKARTI/BANKAKARTI', 'payment_platform' => $draft->paymentPlatform, 'payment_date' => $draft->issueDate,
            ]],
            'relationships' => ['sales_invoice' => ['data' => ['type' => 'sales_invoices', 'id' => $salesInvoiceRef]]],
        ]]));
    }

    public function jobStatus(string $accessToken, string $companyId, string $jobRef): array
    {
        $attributes = (array) $this->check($this->send($accessToken, 'get', "/{$companyId}/trackable_jobs/".rawurlencode($jobRef)))->json('data.attributes');

        return ['status' => (string) ($attributes['status'] ?? 'running'), 'errors' => array_map('strval', (array) ($attributes['errors'] ?? []))];
    }

    public function activeDocument(string $accessToken, string $companyId, string $salesInvoiceRef): ?array
    {
        $body = $this->check($this->send($accessToken, 'get', "/{$companyId}/sales_invoices/".rawurlencode($salesInvoiceRef).'?include=active_e_document'))->json();
        $ref = $body['data']['relationships']['active_e_document']['data'] ?? null;
        if (! is_array($ref) || ($ref['type'] ?? null) !== 'e_archives') {
            return null;
        }
        $document = collect($body['included'] ?? [])->first(fn (array $i) => $i['type'] === 'e_archives' && (string) $i['id'] === (string) $ref['id']);

        return ['id' => (string) $ref['id'], 'number' => $document['attributes']['invoice_number'] ?? null];
    }

    public function pdfUrl(string $accessToken, string $companyId, string $documentRef): ?string
    {
        $response = $this->check($this->send($accessToken, 'get', "/{$companyId}/e_archives/".rawurlencode($documentRef).'/pdf'));

        return $response->status() === 204 ? null : ($response->json('data.attributes.url') ?? null);
    }

    private function post(string $accessToken, string $path, array $body): Response
    {
        return $this->check($this->send($accessToken, 'post', $path, $body));
    }

    /** @param array<string, string> $fields */
    private function token(array $fields): Tokens
    {
        try {
            $response = Http::asForm()->timeout(15)->post((string) config('invoicing.parasut.token_url'), $fields + [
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

    /** A dropped connection is passing trouble, like a 503: the caller retries later. */
    private function send(string $accessToken, string $method, string $path, array $body = []): Response
    {
        try {
            return Http::withToken($accessToken)->acceptJson()->timeout(15)->{$method}(config('invoicing.parasut.api_url').$path, ...($body === [] ? [] : [$body])); // an empty array would wipe a GET's ?query
        } catch (ConnectionException $e) {
            throw new InvoiceError('Paraşüt unreachable: '.$e->getMessage(), 'network', retryable: true);
        }
    }

    /** The id of what was just created; an answer without one is not a success. */
    private function id(Response $response): string
    {
        $id = (string) $response->json('data.id');

        return $id !== '' ? $id : throw new InvoiceError('Paraşüt: answer without an id', 'empty_id'); // not retried: a contact has no idempotency key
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
