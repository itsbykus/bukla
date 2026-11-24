<?php

namespace App\Filament\Admin\Resources\Orders;

use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Filament\Admin\Resources\Orders\Pages\ListOrders;
use App\Models\Order;
use App\Models\Tenant;
use App\Support\Money;
use App\Tenancy\TenantScope;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * "Ödemeler ve kesintiler" and "Aktarımlar" (spec §12): every tenant's orders, read only.
 * No customer contact details: the platform does not need them here. The admin panel bypasses RLS.
 */
class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 10;

    public static function getNavigationGroup(): ?string
    {
        return __('admin.nav.payments');
    }

    public static function getModelLabel(): string
    {
        return __('admin.orders.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.orders.plural_label');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScope(TenantScope::class)
            ->with(['tenant:id,name', 'offer' => fn ($q) => $q->withoutGlobalScope(TenantScope::class)->select('id', 'name')]);
    }

    public static function table(Table $table): Table
    {
        $money = fn (string $column) => fn (Order $record) => Money::of((int) $record->{$column}, $record->currency)->format('tr');

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('tenant.name')->label(__('admin.orders.tenant'))->searchable(),
                TextColumn::make('offer.name')->label(__('admin.orders.offer')),
                TextColumn::make('amount_minor')->label(__('admin.orders.amount'))->formatStateUsing($money('amount_minor')),
                TextColumn::make('commission_minor')->label(__('admin.orders.commission'))->formatStateUsing($money('commission_minor')),
                TextColumn::make('to_tenant_minor')->label(__('admin.orders.to_tenant'))->formatStateUsing($money('to_tenant_minor')),
                TextColumn::make('status')->label(__('admin.orders.status'))->badge()
                    ->formatStateUsing(fn (OrderStatus $state) => __("earnings.statuses.{$state->value}")),
                TextColumn::make('payout_status')->label(__('admin.orders.payout'))
                    ->formatStateUsing(fn (PayoutStatus $state) => __("earnings.payouts.{$state->value}")),
                TextColumn::make('provider_account')->label(__('admin.orders.account'))
                    ->formatStateUsing(fn (?string $state) => __('admin.orders.accounts.'.($state ?? 'platform'))),
                TextColumn::make('paid_at')->label(__('admin.orders.paid_at'))->dateTime('d.m.Y H:i', 'Europe/Istanbul')->sortable(),
            ])
            ->filters([
                SelectFilter::make('tenant_id')->label(__('admin.orders.tenant'))->searchable()
                    ->options(fn () => Tenant::query()->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('status')->label(__('admin.orders.status'))
                    ->options(collect(OrderStatus::cases())->mapWithKeys(fn (OrderStatus $s) => [$s->value => __("earnings.statuses.{$s->value}")])->all()),
                SelectFilter::make('payout')->label(__('admin.orders.payout'))
                    ->options(['awaiting' => __('earnings.payouts.held'), 'paid_out' => __('earnings.payouts.approved')])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'awaiting' => $query->awaitingPayout(),
                        'paid_out' => $query->paidOut(),
                        default => $query,
                    }),
                SelectFilter::make('month')->label(__('admin.orders.month'))
                    ->options(fn () => collect(range(0, 11))->mapWithKeys(function (int $i) {
                        $month = now('Europe/Istanbul')->startOfMonth()->subMonthsNoOverflow($i);

                        return [$month->format('Y-m') => $month->locale('tr')->translatedFormat('F Y')];
                    })->all())
                    ->query(function (Builder $query, array $data) {
                        if (blank($data['value'] ?? null)) {
                            return $query;
                        }
                        $start = now('Europe/Istanbul')->createFromFormat('Y-m', $data['value'], 'Europe/Istanbul')->startOfMonth();

                        return $query->where('paid_at', '>=', $start->utc())->where('paid_at', '<', $start->addMonthNoOverflow()->utc());
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListOrders::route('/')];
    }
}
