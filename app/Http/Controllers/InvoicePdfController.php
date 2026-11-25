<?php

namespace App\Http\Controllers;

use App\Filament\Esnaf\Pages\Earnings;
use App\Invoicing\Connections;
use App\Invoicing\InvoiceError;
use App\Invoicing\InvoiceProvider;
use App\Models\Invoice;
use App\Models\InvoiceConnection;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Filament\Notifications\Notification;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "Faturayı aç" (Faz 10): the owner is sent to the provider's short-lived PDF link. The link is never
 * stored or shown to customers; it is asked for on every click.
 */
final class InvoicePdfController
{
    public function __invoke(Request $request, int $invoice, InvoiceProvider $provider, Connections $connections, CurrentTenant $current): RedirectResponse
    {
        $tenant = Tenant::query()->where('slug', (string) $request->query('tenant'))->first();
        abort_unless($tenant !== null && $request->user()->canAccessTenant($tenant) && $request->user()->isOwnerOf($tenant), 403);

        return $current->run($tenant, function () use ($invoice, $provider, $connections, $tenant) {
            $row = Invoice::query()->where('status', 'issued')->whereNotNull('document_ref')->find($invoice);
            abort_if($row === null, 404);

            $connection = InvoiceConnection::query()->first();
            try {
                $url = $connection?->isConnected()
                    ? $provider->pdfUrl($connections->accessToken($connection), (string) ($row->company_id ?? $connection->company_id), (string) $row->document_ref)
                    : null;
            } catch (InvoiceError|ConnectionException $e) {
                report($e);
                $url = null;
            }

            if ($url === null) {
                Notification::make()->warning()->title(__('invoicing.errors.pdf'))->send();

                return redirect(Earnings::getUrl(panel: 'esnaf', tenant: $tenant));
            }

            return redirect()->away($url);
        });
    }
}
