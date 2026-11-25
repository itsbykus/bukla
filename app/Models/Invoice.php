<?php

namespace App\Models;

use App\Invoicing\IssueInvoiceJob;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The e-arşiv invoice of one paid order (Faz 10). Each step's id at the provider is kept, so a retry
 * continues where it stopped and never opens a second sales invoice.
 */
class Invoice extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'order_id', 'company_id', 'status', 'contact_ref', 'sales_invoice_ref', 'job_ref', 'document_ref', 'document_number', 'error', 'polls', 'issued_at',
    ];

    protected function casts(): array
    {
        return ['issued_at' => 'immutable_datetime', 'polls' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** Opens and queues the invoice of an order just paid, when the tenant invoices through Bukla. Runs inside the tenant. */
    public static function forPaidOrder(Order $order): void
    {
        $connection = InvoiceConnection::query()->first();
        if ($connection === null || ! $connection->isConnected() || ! $connection->auto_issue) {
            return;
        }
        $invoice = self::query()->firstOrCreate(['order_id' => $order->id]);
        if ($invoice->wasRecentlyCreated) {
            IssueInvoiceJob::dispatch($invoice->id, (string) $order->tenant_id);
        }
    }
}
