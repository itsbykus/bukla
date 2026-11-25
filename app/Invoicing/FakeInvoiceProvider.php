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

    public const DOCUMENT_NUMBER = 'GIB2027000000001';

    public const JOB_ERROR = 'Fatura kesilemedi (deneme)';

    /** @var list<string> job statuses to answer next, then "done" */
    private array $jobStatuses = [];

    /** @var array<string, string> external key => sales invoice id */
    private array $salesInvoices = [];

    /** @var array<string, string> job id => sales invoice id */
    private array $jobs = [];

    /** @var array<string, true> sales invoices that have an issued e-arşiv */
    private array $documents = [];

    /** @param list<string> $statuses */
    public function jobStatusesNext(array $statuses): void
    {
        $this->jobStatuses = $statuses;
    }

    /** That sales invoice already has its e-arşiv (accepted before an answer was lost). */
    public function documentExists(string $salesInvoiceRef): void
    {
        $this->documents[$salesInvoiceRef] = true;
    }

    public function createContact(string $accessToken, string $companyId, InvoiceDraft $draft): string
    {
        $this->record(__FUNCTION__, compact('companyId', 'draft'));

        return 'contact-'.count($this->callsTo(__FUNCTION__));
    }

    public function createSalesInvoice(string $accessToken, string $companyId, string $contactRef, InvoiceDraft $draft): string
    {
        $this->record(__FUNCTION__, compact('companyId', 'contactRef', 'draft'));

        return $this->salesInvoices[$draft->externalKey] ??= 'si-'.count($this->salesInvoices) + 1;
    }

    public function startEArchive(string $accessToken, string $companyId, string $salesInvoiceRef, InvoiceDraft $draft): string
    {
        $this->record(__FUNCTION__, compact('companyId', 'salesInvoiceRef', 'draft'));

        $job = 'job-'.count($this->callsTo(__FUNCTION__));
        $this->jobs[$job] = $salesInvoiceRef;

        return $job;
    }

    public function jobStatus(string $accessToken, string $companyId, string $jobRef): array
    {
        $this->record(__FUNCTION__, compact('companyId', 'jobRef'));
        $status = array_shift($this->jobStatuses) ?? 'done';
        if ($status === 'done' && isset($this->jobs[$jobRef])) {
            $this->documents[$this->jobs[$jobRef]] = true;
        }

        return ['status' => $status, 'errors' => $status === 'error' ? [self::JOB_ERROR] : []];
    }

    public function activeDocument(string $accessToken, string $companyId, string $salesInvoiceRef): ?array
    {
        $this->record(__FUNCTION__, compact('companyId', 'salesInvoiceRef'));

        return isset($this->documents[$salesInvoiceRef]) ? ['id' => 'ea-'.$salesInvoiceRef, 'number' => self::DOCUMENT_NUMBER] : null;
    }

    public function pdfUrl(string $accessToken, string $companyId, string $documentRef): ?string
    {
        $this->record(__FUNCTION__, compact('companyId', 'documentRef'));

        return 'https://example.test/e-arsiv/'.$documentRef.'.pdf';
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
