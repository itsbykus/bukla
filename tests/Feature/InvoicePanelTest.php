<?php

use App\Enums\OrderStatus;
use App\Filament\Esnaf\Pages\Earnings;
use App\Invoicing\InvoiceProvider;
use App\Models\Invoice;
use App\Models\InvoiceConnection;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;

use function Pest\Livewire\livewire;

/** The owner signed in, Paraşüt connected, one paid ₺450 package order. @return array{0: Tenant, 1: Order} */
function invoicePanel(bool $autoIssue = false): array
{
    [$tenant, , , $customer] = bookingFixture();
    actAsEsnafFor($tenant);
    $order = app(CurrentTenant::class)->run($tenant, function () use ($customer, $autoIssue) {
        InvoiceConnection::create([
            'provider' => 'parasut', 'company_id' => '115', 'company_name' => 'Kadir Berber', 'access_token' => 'at', 'refresh_token' => 'rt',
            'token_expires_at' => now()->addMinutes(5), 'vat_rate' => 20, 'auto_issue' => $autoIssue, 'status' => 'connected', 'connected_at' => now(),
        ]);
        $package = Offer::factory()->package()->create(['name' => '5 Seans Paketi', 'price_minor' => 45000]);
        $order = Order::factory()->create(['offer_id' => $package->id, 'customer_id' => $customer->id, 'status' => OrderStatus::Pending]);
        $order->update(['status' => OrderStatus::Paid, 'paid_at' => now()]);

        return $order;
    });

    return [$tenant, $order];
}

function invoiceRow(Tenant $tenant, Order $order, array $attributes): Invoice
{
    return app(CurrentTenant::class)->run($tenant, fn () => Invoice::query()->updateOrCreate(['order_id' => $order->id], $attributes));
}

it('shows the invoice state per order', function () {
    [$tenant, $order] = invoicePanel();

    livewire(Earnings::class)->assertSee(__('invoicing.states.none'));

    invoiceRow($tenant, $order, ['status' => 'issued', 'document_ref' => 'ea-1', 'document_number' => 'GIB2027000000001', 'issued_at' => now()]);
    livewire(Earnings::class)->assertSee('GIB2027000000001');

    invoiceRow($tenant, $order, ['status' => 'failed', 'error' => 'VKN hatalı']);
    livewire(Earnings::class)->assertSee(__('invoicing.states.failed'))->assertSee('VKN hatalı');
});

it('issues an invoice by hand when auto issue is off', function () {
    [$tenant, $order] = invoicePanel();

    livewire(Earnings::class)->callTableAction('issue_invoice', $order);

    expect(app(CurrentTenant::class)->run($tenant, fn () => Invoice::query()->where('order_id', $order->id)->value('status')))->toBe('issued');
});

it('retries a failed invoice', function () {
    [$tenant, $order] = invoicePanel();
    invoiceRow($tenant, $order, ['status' => 'failed', 'error' => 'job_error']);

    livewire(Earnings::class)->callTableAction('retry_invoice', $order);

    expect(app(CurrentTenant::class)->run($tenant, fn () => Invoice::query()->where('order_id', $order->id)->value('status')))->toBe('issued');
});

it('opens the PDF through Paraşüt', function () {
    [$tenant, $order] = invoicePanel();
    $invoice = invoiceRow($tenant, $order, ['status' => 'issued', 'document_ref' => 'ea-1', 'document_number' => 'GIB1', 'issued_at' => now()]);

    $this->get(route('invoice.pdf', ['invoice' => $invoice->id, 'tenant' => $tenant->slug]))->assertRedirect('https://example.test/e-arsiv/ea-1.pdf');
    expect(app(InvoiceProvider::class)->callsTo('pdfUrl')[0]['documentRef'])->toBe('ea-1');
});

it('refuses another tenant\'s invoice and staff', function () {
    [$tenant, $order] = invoicePanel();
    $invoice = invoiceRow($tenant, $order, ['status' => 'issued', 'document_ref' => 'ea-1', 'document_number' => 'GIB1', 'issued_at' => now()]);
    [$other] = bookingFixture(['slug' => 'baska']);
    actAsEsnafFor($other);

    $this->get(route('invoice.pdf', ['invoice' => $invoice->id, 'tenant' => $other->slug]))->assertNotFound();
    $this->get(route('invoice.pdf', ['invoice' => $invoice->id, 'tenant' => $tenant->slug]))->assertForbidden();

    $staff = User::factory()->create();
    $staff->tenants()->attach($tenant, ['role' => 'staff']);
    $this->actingAs($staff)->get(route('invoice.pdf', ['invoice' => $invoice->id, 'tenant' => $tenant->slug]))->assertForbidden();
});

it('warns about the invoice of a refunded order', function () {
    [$tenant, $order] = invoicePanel();
    invoiceRow($tenant, $order, ['status' => 'issued', 'document_ref' => 'ea-1', 'document_number' => 'GIB1', 'issued_at' => now()]);
    app(CurrentTenant::class)->run($tenant, fn () => $order->fresh()->update(['status' => OrderStatus::Refunded, 'refunded_minor' => 45000]));

    livewire(Earnings::class)->assertSee(__('invoicing.refund_note'));
});

it('shows not issued, not failed, for a fully refunded order without an invoice', function () {
    [$tenant, $order] = invoicePanel();
    invoiceRow($tenant, $order, ['status' => 'failed', 'error' => 'order_not_paid']);
    app(CurrentTenant::class)->run($tenant, fn () => $order->fresh()->update(['status' => OrderStatus::Refunded, 'refunded_minor' => 45000]));

    livewire(Earnings::class)->assertSee(__('invoicing.states.none'))->assertDontSee(__('invoicing.states.failed'))
        ->assertDontSee('order_not_paid')->assertTableActionHidden('retry_invoice', $order);
});

it('offers no invoice actions without a Paraşüt connection', function () {
    [$tenant, $order] = invoicePanel();
    app(CurrentTenant::class)->run($tenant, fn () => InvoiceConnection::query()->delete());

    livewire(Earnings::class)->assertTableActionHidden('issue_invoice', $order)->assertDontSee(__('invoicing.states.none'));
});
