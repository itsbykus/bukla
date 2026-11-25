<?php

namespace App\Invoicing;

use App\Models\Invoice;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

/**
 * Carries ids only: a queued job starts without a tenant. After commit: the paid order must be visible.
 * One run at a time per invoice; a run that dies marks the invoice failed, so the owner can retry it.
 */
final class IssueInvoiceJob implements ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3;

    /** Below the database queue's retry_after (90 s): a run makes at most six provider calls of 15 s. */
    public int $timeout = 80;

    public function __construct(public readonly int $invoiceId, public readonly string $tenantId) {}

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping((string) $this->invoiceId))->releaseAfter(30)->expireAfter(180)];
    }

    public function handle(IssueInvoice $issue, CurrentTenant $current): void
    {
        $this->inTenant($current, fn (Invoice $invoice) => $issue->handle($invoice));
    }

    public function failed(Throwable $e): void
    {
        $this->inTenant(app(CurrentTenant::class), function (Invoice $invoice) use ($e) {
            if (in_array($invoice->status, ['pending', 'issuing'], true)) {
                $invoice->update(['status' => 'failed', 'error' => mb_substr('job: '.$e->getMessage(), 0, 500)]);
            }
        });
    }

    private function inTenant(CurrentTenant $current, callable $work): void
    {
        $tenant = Tenant::query()->find($this->tenantId);
        if ($tenant === null) {
            return;
        }
        $current->run($tenant, function () use ($work) {
            $invoice = Invoice::query()->find($this->invoiceId);
            if ($invoice !== null) {
                $work($invoice);
            }
        });
    }
}
