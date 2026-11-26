<?php

namespace App\Filament\Esnaf\Pages;

use App\Enums\OfferType;
use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Invoicing\IssueInvoiceJob;
use App\Models\CustomerPackage;
use App\Models\Invoice;
use App\Models\InvoiceConnection;
use App\Models\Order;
use App\Models\Tenant;
use App\Panel\Earnings as EarningsFigures;
use App\Panel\Visibility;
use App\Payments\PaymentProviderError;
use App\Payments\RefundOrder;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * "Kazançlar" (spec §12): every order with what the tenant keeps, the transfer state, and the
 * four totals from App\Panel\Earnings. A package (unused) or a file can be refunded here; an
 * appointment's payment is refunded by cancelling the appointment. Owner only.
 */
class Earnings extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'kazanclar';

    public static function getNavigationLabel(): string
    {
        return __('earnings.title');
    }

    public static function canAccess(): bool
    {
        return Visibility::isOwner();
    }

    public function getTitle(): string
    {
        return __('earnings.title');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Html::make(fn () => view('filament.esnaf.earnings-figures', ['figures' => $this->figures()])->render()),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        $tenant = $this->tenant();
        $money = fn (int $minor) => Money::of($minor, $tenant->currency)->format(app()->getLocale());
        $invoicing = InvoiceConnection::query()->first(); // e-arşiv in the tenant's name (Faz 10)
        $canInvoice = fn (Order $record) => $invoicing?->isConnected() === true && in_array($record->status, [OrderStatus::Paid, OrderStatus::PartiallyRefunded], true);

        return $table
            ->query(Order::query()->with('offer', 'customer', 'refunds', 'invoice')->whereNotNull('paid_at'))
            ->defaultSort('paid_at', 'desc')
            ->columns([
                TextColumn::make('paid_at')->label(__('earnings.fields.date'))
                    ->formatStateUsing(fn ($state) => $state->setTimezone($tenant->timezone)->format('d.m.Y H.i')),
                TextColumn::make('customer.name')->label(__('earnings.fields.customer'))->searchable(),
                TextColumn::make('offer.name')->label(__('earnings.fields.offer')),
                TextColumn::make('amount_minor')->label(__('earnings.fields.charged'))->formatStateUsing(fn (int $state) => $money($state)),
                TextColumn::make('commission_minor')->label(__('earnings.fields.commission'))->formatStateUsing(fn (int $state) => $money($state)),
                TextColumn::make('kept')->label(__('earnings.fields.kept'))
                    ->state(fn (Order $record) => $money($record->tenantShareMinor())),
                TextColumn::make('status')->label(__('earnings.fields.status'))->badge()
                    ->formatStateUsing(fn (OrderStatus $state) => __("earnings.statuses.{$state->value}")),
                TextColumn::make('payout_status')->label(__('earnings.fields.payout'))->badge()
                    ->formatStateUsing(fn (PayoutStatus $state) => __("earnings.payouts.{$state->value}")),
                TextColumn::make('invoice_state')->label(__('invoicing.column'))->visible($invoicing !== null)
                    // A fully refunded order has nothing to invoice unless it already was: not "failed".
                    ->state(fn (Order $record) => match ($record->status === OrderStatus::Refunded && $record->invoice?->status !== 'issued' ? null : $record->invoice?->status) {
                        'issued' => $record->invoice->document_number ?? __('invoicing.states.issued'),
                        'pending', 'issuing' => __('invoicing.states.issuing'),
                        'failed' => __('invoicing.states.failed'),
                        default => __('invoicing.states.none'),
                    })
                    ->description(fn (Order $record) => match (true) {
                        $record->invoice?->status === 'failed' && $record->status !== OrderStatus::Refunded => mb_substr((string) $record->invoice->error, 0, 120),
                        $record->invoice?->status === 'issued' && in_array($record->status, [OrderStatus::Refunded, OrderStatus::PartiallyRefunded], true) => __('invoicing.refund_note'),
                        default => null,
                    }),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('earnings.fields.status'))
                    ->options(collect(OrderStatus::cases())->mapWithKeys(fn (OrderStatus $s) => [$s->value => __("earnings.statuses.{$s->value}")])),
                SelectFilter::make('payout_status')->label(__('earnings.fields.payout'))
                    ->options(collect(PayoutStatus::cases())->mapWithKeys(fn (PayoutStatus $s) => [$s->value => __("earnings.payouts.{$s->value}")])),
                SelectFilter::make('month')->label(__('earnings.fields.month'))
                    ->options(fn () => collect(range(0, 11))->mapWithKeys(function (int $i) use ($tenant) {
                        $month = now($tenant->timezone)->startOfMonth()->subMonthsNoOverflow($i);

                        return [$month->format('Y-m') => $month->locale(app()->getLocale())->translatedFormat('F Y')];
                    })->all())
                    ->query(function (Builder $query, array $data) use ($tenant) {
                        if (blank($data['value'] ?? null)) {
                            return $query;
                        }
                        $start = now($tenant->timezone)->createFromFormat('Y-m', $data['value'], $tenant->timezone)->startOfMonth();

                        return $query->where('paid_at', '>=', $start->utc())->where('paid_at', '<', $start->addMonthNoOverflow()->utc());
                    }),
            ])
            ->recordActions([
                Action::make('issue_invoice')->label(__('invoicing.actions.issue'))->color('gray')
                    ->visible(fn (Order $record) => $canInvoice($record) && $record->invoice === null)
                    ->action(function (Order $record) {
                        $invoice = Invoice::query()->firstOrCreate(['order_id' => $record->id]);
                        IssueInvoiceJob::dispatch($invoice->id, (string) $record->tenant_id);
                        Notification::make()->success()->title(__('invoicing.queued'))->send();
                    }),
                Action::make('retry_invoice')->label(__('invoicing.actions.retry'))->color('gray')
                    ->visible(fn (Order $record) => $canInvoice($record) && $record->invoice?->status === 'failed')
                    ->action(function (Order $record) {
                        $record->invoice->update(['status' => 'pending', 'error' => null, 'polls' => 0]);
                        IssueInvoiceJob::dispatch($record->invoice->id, (string) $record->tenant_id);
                        Notification::make()->success()->title(__('invoicing.queued'))->send();
                    }),
                Action::make('open_invoice')->label(__('invoicing.actions.open'))->color('gray')
                    ->visible(fn (Order $record) => $record->invoice?->status === 'issued')
                    ->url(fn (Order $record) => route('invoice.pdf', ['invoice' => $record->invoice->id, 'tenant' => Filament::getTenant()->slug]))
                    ->openUrlInNewTab(),
                Action::make('refund')->label(__('earnings.refund'))->color('danger')
                    ->requiresConfirmation()->modalDescription(fn (Order $record) => __('earnings.refund_confirm', ['amount' => $money($record->amount_minor - $record->refunded_minor)]))
                    ->visible(fn (Order $record) => self::refundable($record))
                    ->action(function (Order $record) {
                        try {
                            $done = self::refundPackageOrder($record);
                        } catch (PaymentProviderError $e) {
                            Notification::make()->danger()->title(__('appointments.refund_failed', ['message' => $e->getMessage()]))->send();

                            return;
                        }
                        $done
                            ? Notification::make()->success()->title(__('earnings.refunded'))->send()
                            : Notification::make()->warning()->title(__('earnings.refund_used'))->send();
                    }),
            ]);
    }

    /**
     * One transaction: lock the balance (the booking flow locks the same row before spending a
     * session), check it is still unused, close it, then refund. A refused refund rolls the closing back.
     *
     * @return bool false when a session was used meanwhile (nothing refunded)
     */
    public static function refundPackageOrder(Order $order): bool
    {
        return DB::transaction(function () use ($order) {
            $balance = CustomerPackage::query()->where('order_id', $order->id)->lockForUpdate()->first();
            // Checked again under the lock: a used package, or a membership month that has started meanwhile.
            if ($balance !== null && ($balance->sessions_used > 0 || ($balance->isMembership() && $balance->starts_at->lte(now())))) {
                return false;
            }
            // The balance closes; a file link stops working on its own (refunded order → 410).
            $balance?->update(['expires_at' => now()]);
            app(RefundOrder::class)->handle($order, null, 'tenant', (string) request()->ip());

            return true;
        });
    }

    /** A package nobody used yet, a membership month not started yet, or a file. Appointment payments are refunded by cancelling. */
    private static function refundable(Order $order): bool
    {
        if ($order->appointment_id !== null || $order->status !== OrderStatus::Paid) {
            return false;
        }

        return match ($order->offer->type) {
            OfferType::Digital => true,
            OfferType::Package => CustomerPackage::query()->where('order_id', $order->id)->where('sessions_used', 0)->exists(),
            // A membership month only before it starts (Faz 8): a started month is not refunded.
            OfferType::Membership => CustomerPackage::query()->where('order_id', $order->id)->where('sessions_used', 0)->where('starts_at', '>', now())->exists(),
            default => false,
        };
    }

    /** @return array<string, string> */
    private function figures(): array
    {
        $tenant = $this->tenant();
        $earnings = app(EarningsFigures::class);
        $money = fn (int $minor) => Money::of($minor, $tenant->currency)->format(app()->getLocale());

        return [
            'month' => $money($earnings->thisMonth($tenant)),
            'awaiting' => $money($earnings->awaitingPayout($tenant)),
            'paid_out_month' => $money($earnings->paidOut($tenant, $earnings->monthStart($tenant))),
            'paid_out_total' => $money($earnings->paidOut($tenant)),
        ];
    }

    private function tenant(): Tenant
    {
        return Filament::getTenant();
    }
}
