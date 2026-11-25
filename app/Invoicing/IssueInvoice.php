<?php

namespace App\Invoicing;

use App\Enums\OrderStatus;
use App\Models\Invoice;
use App\Models\InvoiceConnection;
use Illuminate\Http\Client\ConnectionException;

/**
 * Issues one order's e-arşiv step by step (contact → sales invoice → e-arşiv job → document), saving
 * each id at once. A running job is asked again later; an error leaves the sales invoice and forgets
 * the job, so "retry" starts again from the e-arşiv step. Runs inside the tenant.
 */
final class IssueInvoice
{
    public function __construct(
        private readonly InvoiceProvider $provider,
        private readonly Connections $connections,
    ) {}

    public function handle(Invoice $invoice): void
    {
        if (! in_array($invoice->status, ['pending', 'issuing'], true)) {
            return;
        }
        // Paid and refunded in one go (a lost slot) or refunded before the queue ran: nothing to invoice yet.
        if ($invoice->sales_invoice_ref === null && ! in_array($invoice->order->status, [OrderStatus::Paid, OrderStatus::PartiallyRefunded], true)) {
            $this->fail($invoice, 'order_not_paid');

            return;
        }
        $connection = InvoiceConnection::query()->first();
        if ($connection === null || ! $connection->isConnected()) {
            $this->fail($invoice, 'not_connected');

            return;
        }

        // An invoice lives in the Paraşüt company it was started in; before its sales invoice exists it may move.
        $company = (string) $connection->company_id;
        if ($invoice->company_id !== null && $invoice->company_id !== $company) {
            if ($invoice->sales_invoice_ref !== null) {
                $this->fail($invoice, 'company_changed');

                return;
            }
            $invoice->contact_ref = null;
        }
        $invoice->company_id = $company;

        try {
            $token = $this->connections->accessToken($connection);
            $draft = InvoiceDraft::for($invoice->order, $connection);

            $invoice->contact_ref ??= Invoice::query()->whereNotNull('contact_ref')->whereKeyNot($invoice->id)->where('company_id', $company)
                ->whereHas('order', fn ($q) => $q->where('customer_id', $invoice->order->customer_id))->value('contact_ref')
                ?? $this->provider->createContact($token, $company, $draft);
            $invoice->save();

            $invoice->sales_invoice_ref ??= $this->provider->createSalesInvoice($token, $company, $invoice->contact_ref, $draft);
            $invoice->save();

            if ($invoice->job_ref === null) {
                // The e-arşiv may have been accepted before a lost answer: never ask for a second one.
                $issued = $this->provider->activeDocument($token, $company, $invoice->sales_invoice_ref);
                if ($issued !== null) {
                    $this->issued($invoice, $issued);

                    return;
                }
                $invoice->fill(['job_ref' => $this->provider->startEArchive($token, $company, $invoice->sales_invoice_ref, $draft), 'status' => 'issuing', 'polls' => 0])->save();
            }

            $job = $this->provider->jobStatus($token, $company, $invoice->job_ref);
            $document = $job['status'] === 'done' ? $this->provider->activeDocument($token, $company, $invoice->sales_invoice_ref) : null;
        } catch (InvoiceError $e) {
            // A passing problem (429, 5xx) is asked again later; anything else needs the owner.
            $e->retryable ? $this->askAgainLater($invoice) : $this->fail($invoice, $e->providerCode.' '.$e->getMessage());

            return;
        } catch (ConnectionException) {
            $this->askAgainLater($invoice);

            return;
        }

        if ($job['status'] === 'error') {
            $invoice->update(['job_ref' => null]);
            $this->fail($invoice, implode(' ', $job['errors']) ?: 'job_error');

            return;
        }
        if ($document === null) { // still running (or done but the document is not linked yet)
            $this->askAgainLater($invoice);

            return;
        }

        $this->issued($invoice, $document);
    }

    /** @param array{id: string, number: ?string} $document */
    private function issued(Invoice $invoice, array $document): void
    {
        $invoice->update(['status' => 'issued', 'document_ref' => $document['id'], 'document_number' => $document['number'], 'error' => null, 'issued_at' => now()]);
    }

    private function askAgainLater(Invoice $invoice): void
    {
        if ($invoice->polls >= config('invoicing.max_polls')) {
            $this->fail($invoice, 'timeout');

            return;
        }
        $invoice->update(['status' => 'issuing', 'polls' => $invoice->polls + 1]);
        IssueInvoiceJob::dispatch($invoice->id, (string) $invoice->tenant_id)->delay(now()->addSeconds((int) config('invoicing.poll_seconds')));
    }

    private function fail(Invoice $invoice, string $error): void
    {
        $invoice->update(['status' => 'failed', 'error' => mb_substr($error, 0, 500)]);
    }
}
