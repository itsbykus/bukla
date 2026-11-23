<?php

namespace App\Filament\Esnaf\Pages;

use App\Enums\OfferType;
use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Models\CustomerPackage;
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

        return $table
            ->query(Order::query()->with('offer', 'customer', 'refunds')->whereNotNull('paid_at'))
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
                Action::make('refund')->label(__('earnings.refund'))->color('danger')
                    ->requiresConfirmation()->modalDescription(fn (Order $record) => __('earnings.refund_confirm', ['amount' => $money($record->amount_minor - $record->refunded_minor)]))
                    ->visible(fn (Order $record) => self::refundable($record))
                    ->action(function (Order $record) {
                        try {
                            app(RefundOrder::class)->handle($record, null, 'tenant', (string) request()->ip());
                        } catch (PaymentProviderError $e) {
                            Notification::make()->danger()->title(__('appointments.refund_failed', ['message' => $e->getMessage()]))->send();

                            return;
                        }
                        // The balance closes; a file link stops working on its own (refunded order → 410).
                        CustomerPackage::query()->where('order_id', $record->id)->update(['expires_at' => now()]);
                        Notification::make()->success()->title(__('earnings.refunded'))->send();
                    }),
            ]);
    }

    /** A package nobody used yet, or a file. Appointment payments are refunded by cancelling. */
    private static function refundable(Order $order): bool
    {
        if ($order->appointment_id !== null || $order->status !== OrderStatus::Paid) {
            return false;
        }

        return match ($order->offer->type) {
            OfferType::Digital => true,
            OfferType::Package => CustomerPackage::query()->where('order_id', $order->id)->where('sessions_used', 0)->exists(),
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
