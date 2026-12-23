<?php

use App\Enums\OrderStatus;
use App\Invoicing\FakeInvoiceProvider;
use App\Invoicing\InvoiceDraft;
use App\Invoicing\InvoiceError;
use App\Invoicing\InvoiceProvider;
use App\Invoicing\IssueInvoice;
use App\Invoicing\IssueInvoiceJob;
use App\Models\Invoice;
use App\Models\InvoiceConnection;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;

beforeEach(fn () => Carbon::setTestNow('2027-01-04 09:00:00'));
afterEach(fn () => Carbon::setTestNow());

function invoiceProvider(): FakeInvoiceProvider
{
    return app(InvoiceProvider::class);
}

/** A tenant connected to Paraşüt (optionally) and a ₺450 package order, still pending. @return array{0: Tenant, 1: Order} */
function invoiceFixture(bool $connected = true, bool $autoIssue = true): array
{
    [$tenant, , , $customer] = bookingFixture();
    $order = app(CurrentTenant::class)->run($tenant, function () use ($connected, $autoIssue, $customer) {
        if ($connected) {
            InvoiceConnection::create([
                'provider' => 'parasut', 'company_id' => '115', 'company_name' => 'Kadir Berber', 'access_token' => 'at', 'refresh_token' => 'rt',
                'token_expires_at' => now()->addMinutes(5), 'vat_rate' => 20, 'auto_issue' => $autoIssue, 'status' => 'connected', 'connected_at' => now(),
            ]);
        }
        $customer->update(['name' => 'Zeynep Kaya', 'email' => 'zeynep@example.com']);
        $package = Offer::factory()->package()->create(['name' => '5 Seans Paketi', 'price_minor' => 45000]);

        return Order::factory()->create(['offer_id' => $package->id, 'customer_id' => $customer->id, 'status' => OrderStatus::Pending]);
    });

    return [$tenant, $order];
}

function payOrder(Tenant $tenant, Order $order): void
{
    app(CurrentTenant::class)->run($tenant, fn () => $order->fresh()->update(['status' => OrderStatus::Paid, 'paid_at' => now()]));
}

function invoiceOf(Tenant $tenant, Order $order): ?Invoice
{
    return app(CurrentTenant::class)->run($tenant, fn () => Invoice::query()->where('order_id', $order->id)->first());
}

it('issues an e-archive when an order is paid', function () {
    [$tenant, $order] = invoiceFixture();

    payOrder($tenant, $order);

    $invoice = invoiceOf($tenant, $order);
    expect($invoice->status)->toBe('issued')->and($invoice->document_number)->toBe(FakeInvoiceProvider::DOCUMENT_NUMBER)
        ->and($invoice->issued_at)->not->toBeNull();
    expect(collect(['createContact', 'createSalesInvoice', 'startEArchive', 'jobStatus', 'activeDocument'])->map(fn ($m) => count(invoiceProvider()->callsTo($m)))->all())
        ->toBe([1, 1, 1, 1, 2]); // activeDocument: once before asking (a lost answer), once when done
    $draft = invoiceProvider()->callsTo('createSalesInvoice')[0]['draft'];
    expect($draft->issueDate)->toBe('2027-01-04')->and($draft->vatRate)->toBe(20)->and($draft->netUnitPrice)->toBe('375.0000')
        ->and($draft->lineDescription)->toBe('5 Seans Paketi')->and($draft->contactName)->toBe('Zeynep Kaya')
        ->and($draft->saleUrl)->toBe(tenantUrl($tenant->slug, ''))->and($draft->paymentPlatform)->toBe('iyzico');
});

it('does nothing without a connection or with auto issue off', function () {
    [$tenant, $order] = invoiceFixture(connected: false);
    payOrder($tenant, $order);
    [$tenant2, $order2] = invoiceFixture(autoIssue: false);
    payOrder($tenant2, $order2);

    expect(invoiceOf($tenant, $order))->toBeNull()->and(invoiceOf($tenant2, $order2))->toBeNull()
        ->and(invoiceProvider()->callsTo('createSalesInvoice'))->toBe([]);
});

it('never opens a second sales invoice for the same order', function () {
    [$tenant, $order] = invoiceFixture();
    payOrder($tenant, $order);
    $invoice = invoiceOf($tenant, $order);

    IssueInvoiceJob::dispatchSync($invoice->id, $tenant->id);
    app(CurrentTenant::class)->run($tenant, fn () => $invoice->fresh()->update(['status' => 'pending']));
    IssueInvoiceJob::dispatchSync($invoice->id, $tenant->id);

    expect(invoiceProvider()->callsTo('createSalesInvoice'))->toHaveCount(1)->and(invoiceProvider()->callsTo('startEArchive'))->toHaveCount(1);
});

it('sends a net unit price that adds back up to the gross', function (int $gross) {
    $net = InvoiceDraft::netUnitPrice($gross, 20);

    expect((int) round(round((float) $net * 1.2, 2) * 100))->toBe($gross)->and($net)->toMatch('/^\d+\.\d{4}$/');
})->with([19900, 45000, 123456, 100, 99999]);

it('waits for a running Paraşüt job', function () {
    Queue::fake();
    [$tenant, $order] = invoiceFixture();
    payOrder($tenant, $order);
    $invoice = invoiceOf($tenant, $order);
    invoiceProvider()->jobStatusesNext(['running']);

    // Queue::fake() also catches dispatchSync of a queued job: run the step itself.
    app(CurrentTenant::class)->run($tenant, fn () => app(IssueInvoice::class)->handle($invoice->fresh()));

    expect(invoiceOf($tenant, $order)->status)->toBe('issuing')->and(invoiceOf($tenant, $order)->polls)->toBe(1);
    Queue::assertPushed(IssueInvoiceJob::class, fn (IssueInvoiceJob $job) => $job->invoiceId === $invoice->id && $job->delay !== null);
});

it('fails with Paraşüt\'s message and retries from the e-archive step', function () {
    [$tenant, $order] = invoiceFixture();
    invoiceProvider()->jobStatusesNext(['error']);

    payOrder($tenant, $order);

    $invoice = invoiceOf($tenant, $order);
    expect($invoice->status)->toBe('failed')->and($invoice->error)->toContain(FakeInvoiceProvider::JOB_ERROR)
        ->and($invoice->sales_invoice_ref)->not->toBeNull()->and($invoice->job_ref)->toBeNull();

    app(CurrentTenant::class)->run($tenant, fn () => $invoice->update(['status' => 'pending', 'error' => null]));
    IssueInvoiceJob::dispatchSync($invoice->id, $tenant->id);

    expect(invoiceOf($tenant, $order)->status)->toBe('issued')
        ->and(invoiceProvider()->callsTo('createSalesInvoice'))->toHaveCount(1)->and(invoiceProvider()->callsTo('startEArchive'))->toHaveCount(2);
});

it('reuses the customer\'s Paraşüt contact', function () {
    [$tenant, $order] = invoiceFixture();
    payOrder($tenant, $order);
    $second = app(CurrentTenant::class)->run($tenant, fn () => Order::factory()->create(['offer_id' => $order->offer_id, 'customer_id' => $order->customer_id, 'status' => OrderStatus::Pending]));

    payOrder($tenant, $second);

    expect(invoiceProvider()->callsTo('createContact'))->toHaveCount(1)
        ->and(invoiceOf($tenant, $second)->contact_ref)->toBe(invoiceOf($tenant, $order)->contact_ref);
});

it('fails an invoice when the connection broke', function () {
    [$tenant, $order] = invoiceFixture();
    app(CurrentTenant::class)->run($tenant, fn () => InvoiceConnection::query()->update(['token_expires_at' => now()->subMinute()]));
    invoiceProvider()->failNext('refresh', new InvoiceError('invalid_grant', 'invalid_grant', disconnects: true));

    payOrder($tenant, $order);

    expect(invoiceOf($tenant, $order)->status)->toBe('failed');
});

// Security review: CompleteCheckout can mark an order paid and refund it in the same transaction (slot lost):
// the queued invoice then finds a refunded order and must not invoice it.
it('does not invoice an order refunded before the job ran', function () {
    [$tenant, $order] = invoiceFixture();

    app(CurrentTenant::class)->run($tenant, fn () => DB::transaction(function () use ($order) {
        $order->fresh()->update(['status' => OrderStatus::Paid, 'paid_at' => now()]);
        $order->fresh()->update(['status' => OrderStatus::Refunded, 'refunded_minor' => 45000]);
    }));

    expect(invoiceOf($tenant, $order)->status)->toBe('failed')->and(invoiceOf($tenant, $order)->error)->toBe('order_not_paid')
        ->and(invoiceProvider()->callsTo('createSalesInvoice'))->toBe([]);
});

// Final review I2: a job that dies must not leave the invoice "issuing" with no retry button.
it('marks the invoice failed when its job dies', function () {
    Queue::fake();
    [$tenant, $order] = invoiceFixture();
    payOrder($tenant, $order);
    $invoice = invoiceOf($tenant, $order);

    (new IssueInvoiceJob($invoice->id, $tenant->id))->failed(new RuntimeException('worker timed out'));

    expect(invoiceOf($tenant, $order)->status)->toBe('failed')->and(invoiceOf($tenant, $order)->error)->toContain('worker timed out');
});

// Final review I3: the e-arşiv was accepted but the answer was lost: retry finds the document instead of posting again.
it('finds an e-archive issued before a lost answer', function () {
    Queue::fake();
    [$tenant, $order] = invoiceFixture();
    payOrder($tenant, $order);
    $invoice = invoiceOf($tenant, $order);
    app(CurrentTenant::class)->run($tenant, fn () => $invoice->update(['contact_ref' => 'contact-1', 'sales_invoice_ref' => 'si-9', 'company_id' => '115']));
    invoiceProvider()->documentExists('si-9');

    app(CurrentTenant::class)->run($tenant, fn () => app(IssueInvoice::class)->handle($invoice->fresh()));

    expect(invoiceOf($tenant, $order)->status)->toBe('issued')->and(invoiceProvider()->callsTo('startEArchive'))->toBe([]);
});

// Final review I4: after reconnecting to another Paraşüt company, contacts of the old company are not reused.
it('does not reuse a contact from another Paraşüt company', function () {
    [$tenant, $order] = invoiceFixture();
    payOrder($tenant, $order);
    app(CurrentTenant::class)->run($tenant, fn () => InvoiceConnection::query()->update(['company_id' => '999']));
    $second = app(CurrentTenant::class)->run($tenant, fn () => Order::factory()->create(['offer_id' => $order->offer_id, 'customer_id' => $order->customer_id, 'status' => OrderStatus::Pending]));

    payOrder($tenant, $second);

    expect(invoiceProvider()->callsTo('createContact'))->toHaveCount(2)
        ->and(invoiceOf($tenant, $second)->company_id)->toBe('999')->and(invoiceOf($tenant, $order)->company_id)->toBe('115');
});

// Final review I5: a passing problem at Paraşüt (429, 5xx, network) is retried later, not failed.
it('retries a temporary Paraşüt error later', function () {
    Queue::fake();
    [$tenant, $order] = invoiceFixture();
    payOrder($tenant, $order);
    $invoice = invoiceOf($tenant, $order);
    invoiceProvider()->failNext('createSalesInvoice', new InvoiceError('Paraşüt 503', 'http_503', retryable: true));

    app(CurrentTenant::class)->run($tenant, fn () => app(IssueInvoice::class)->handle($invoice->fresh()));

    expect(invoiceOf($tenant, $order)->status)->toBe('issuing');
    Queue::assertPushed(IssueInvoiceJob::class, fn (IssueInvoiceJob $job) => $job->delay !== null);
});

// Final review I6: two workers never run the same invoice at once.
it('never runs two jobs for the same invoice at once', function () {
    $middleware = (new IssueInvoiceJob(7, 'tenant'))->middleware();

    expect($middleware[0])->toBeInstanceOf(WithoutOverlapping::class)
        ->and($middleware[0]->key)->toBe('7');
});
