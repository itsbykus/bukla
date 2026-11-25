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

    /** A final-consumer contact (person, GİB's unknown-TCKN number). @return string the provider's contact id */
    public function createContact(string $accessToken, string $companyId, InvoiceDraft $draft): string;

    /** One sales invoice with a single description line; the draft's external key makes it once per order. */
    public function createSalesInvoice(string $accessToken, string $companyId, string $contactRef, InvoiceDraft $draft): string;

    /** Asks for the e-arşiv of that sales invoice; returns the provider's job id (it runs asynchronously). */
    public function startEArchive(string $accessToken, string $companyId, string $salesInvoiceRef, InvoiceDraft $draft): string;

    /** @return array{status: string, errors: list<string>} status: running | done | error */
    public function jobStatus(string $accessToken, string $companyId, string $jobRef): array;

    /** @return array{id: string, number: ?string}|null the issued e-arşiv, null while not linked yet */
    public function activeDocument(string $accessToken, string $companyId, string $salesInvoiceRef): ?array;

    /** A short-lived PDF link, null while the PDF is not ready. */
    public function pdfUrl(string $accessToken, string $companyId, string $documentRef): ?string;
}
