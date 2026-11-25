<?php

namespace App\Invoicing;

use App\Models\Invoice;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;

/** Carries ids only: a queued job starts without a tenant. After commit: the paid order must be visible. */
final class IssueInvoiceJob implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(public readonly int $invoiceId, public readonly string $tenantId) {}

    public function handle(IssueInvoice $issue, CurrentTenant $current): void
    {
        $tenant = Tenant::query()->find($this->tenantId);
        if ($tenant === null) {
            return;
        }
        $current->run($tenant, function () use ($issue) {
            $invoice = Invoice::query()->find($this->invoiceId);
            if ($invoice !== null) {
                $issue->handle($invoice);
            }
        });
    }
}
