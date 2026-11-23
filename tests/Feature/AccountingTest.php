<?php

use App\Accounting\MonthlySummary;
use App\Accounting\RecordOrderEntries;
use App\Accounting\XlsxExport;
use App\Filament\Esnaf\Pages\MonthlyReport;
use App\Filament\Esnaf\Resources\LedgerEntries\Pages\CreateLedgerEntry;
use App\Filament\Esnaf\Resources\LedgerEntries\Pages\ListLedgerEntries;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Payments\PaymentGateway;
use App\Payments\RefundOrder;
use App\Support\Money;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Carbon;
use OpenSpout\Reader\XLSX\Reader;

use function Pest\Livewire\livewire;

// paidFixture: now = Monday 2027-01-04 06:00 UTC; Profesyonel plan (3%): ₺450 → ₺13,50 fee.
afterEach(fn () => Carbon::setTestNow());

function ledger($tenant): array
{
    return app(CurrentTenant::class)->run($tenant, fn () => LedgerEntry::query()->orderBy('id')->get()
        ->map(fn (LedgerEntry $e) => [$e->type, $e->category, $e->amount_minor, $e->source])->all());
}

it('records sales and the platform fee when an order is paid, once', function () {
    $fx = paidFixture();
    $order = pendingOrder($fx);
    app(PaymentGateway::class)->settle($order->provider_token, paid: true);
    $this->post('/odeme/donus', ['token' => $order->provider_token]);
    $this->post('/webhooks/iyzico', ['token' => $order->provider_token]);

    expect(ledger($fx[0]))->toBe([['income', 'sales', 45000, 'auto'], ['expense', 'platform_fee', 1350, 'auto']]);
});

it('writes minus entries for a refund', function () {
    $fx = paidFixture();
    $order = paidOrder($fx);

    app(CurrentTenant::class)->run($fx[0], fn () => app(RefundOrder::class)->handle($order->fresh(), Money::of(22500, 'TRY'), 'tenant'));

    expect(array_slice(ledger($fx[0]), 2))->toBe([['income', 'sales', -22500, 'auto'], ['expense', 'platform_fee', -675, 'auto']]);
    $summary = app(MonthlySummary::class)->for($fx[0], 2027, 1);
    expect($summary['income'])->toBe(22500)->and($summary['expense'])->toBe(675)->and($summary['net'])->toBe(21825);
});

it('counts by the tenant\'s day and month, not UTC', function () {
    $fx = paidFixture();
    $order = paidOrder($fx);
    app(CurrentTenant::class)->run($fx[0], function () use ($order) {
        LedgerEntry::query()->delete();
        $order->update(['paid_at' => '2027-01-31 21:30:00']); // 1 Feb 00.30 Istanbul
        app(RecordOrderEntries::class)->paid($order->fresh());
    });

    expect(app(MonthlySummary::class)->for($fx[0], 2027, 1)['income'])->toBe(0)
        ->and(app(MonthlySummary::class)->for($fx[0], 2027, 2)['income'])->toBe(45000);
});

it('lets the owner add manual entries but not edit automatic ones', function () {
    $fx = paidFixture();
    paidOrder($fx);
    actAsEsnafFor($fx[0]);

    livewire(CreateLedgerEntry::class)->fillForm([
        'occurred_on' => '2027-01-03', 'type' => 'expense', 'category' => 'rent', 'amount_minor' => '7500', 'description' => 'Ocak kirası',
    ])->call('create')->assertHasNoFormErrors();
    livewire(CreateLedgerEntry::class)->fillForm(['occurred_on' => '2027-01-03', 'type' => 'income', 'category' => 'sales', 'amount_minor' => '10'])
        ->call('create')->assertHasFormErrors(['category']);

    $auto = LedgerEntry::query()->where('source', 'auto')->first();
    $manual = LedgerEntry::query()->where('source', 'manual')->sole();
    expect($manual->amount_minor)->toBe(750000);
    livewire(ListLedgerEntries::class)->assertTableActionHidden('edit', $auto)->assertTableActionHidden('delete', $auto)
        ->assertTableActionVisible('edit', $manual);
});

it('exports the month as xlsx with totals', function () {
    $fx = paidFixture();
    paidOrder($fx);
    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    app(CurrentTenant::class)->run($fx[0], fn () => app(XlsxExport::class)->write($fx[0], 2027, 1, $path));

    $reader = new Reader;
    $reader->open($path);
    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
    }
    $reader->close();

    expect($rows)->toHaveCount(4) // header, two entries, totals
        ->and($rows[0][0])->toBe(__('accounting.export.date'))
        ->and($rows[1][4])->toEqual(450)
        ->and($rows[3][4])->toEqual(436.5);

    actAsEsnafFor($fx[0]);
    livewire(MonthlyReport::class)->set('month', '2027-01')->call('downloadXlsx')->assertFileDownloaded("bukla-{$fx[0]->slug}-2027-01.xlsx");
});

it('prints the month summary', function () {
    $fx = paidFixture();
    paidOrder($fx);
    actAsEsnafFor($fx[0]);

    livewire(MonthlyReport::class)->set('month', '2027-01')
        ->assertSee($fx[0]->name)->assertSee('Ocak 2027')->assertSee('₺436,50')->assertSeeHtml('id="bukla-report"');
});

it('keeps reports to owners of this tenant', function () {
    [$tenant] = bookingFixture();
    $staff = User::factory()->create();
    $staff->tenants()->attach($tenant, ['role' => 'staff']);
    actAsEsnafFor($tenant);
    $this->actingAs($staff);

    expect(MonthlyReport::canAccess())->toBeFalse();
    $this->get(MonthlyReport::getUrl(tenant: $tenant))->assertForbidden();
});
