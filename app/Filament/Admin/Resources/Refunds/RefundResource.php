<?php

namespace App\Filament\Admin\Resources\Refunds;

use App\Filament\Admin\Resources\Refunds\Pages\ListRefunds;
use App\Models\Refund;
use App\Support\Money;
use App\Tenancy\TenantScope;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** "İadeler" (spec §12): every tenant's refunds with the commission given back, read only. */
class RefundResource extends Resource
{
    protected static ?string $model = Refund::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnLeft;

    protected static ?int $navigationSort = 11;

    public static function getNavigationGroup(): ?string
    {
        return __('admin.nav.payments');
    }

    public static function getModelLabel(): string
    {
        return __('admin.refunds.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.refunds.plural_label');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScope(TenantScope::class)
            ->with(['tenant:id,name', 'order' => fn ($q) => $q->withoutGlobalScope(TenantScope::class)->select('id', 'currency')]);
    }

    public static function table(Table $table): Table
    {
        $money = fn (string $column) => fn (Refund $record) => Money::of((int) $record->{$column}, $record->order?->currency ?? 'TRY')->format('tr');

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('tenant.name')->label(__('admin.orders.tenant'))->searchable(),
                TextColumn::make('order_id')->label(__('admin.refunds.order')),
                TextColumn::make('amount_minor')->label(__('admin.refunds.amount'))->formatStateUsing($money('amount_minor')),
                TextColumn::make('commission_minor')->label(__('admin.refunds.commission'))->formatStateUsing($money('commission_minor')),
                TextColumn::make('reason')->label(__('admin.refunds.reason'))->formatStateUsing(fn (string $state) => __("admin.refunds.reasons.{$state}")),
                TextColumn::make('created_at')->label(__('admin.refunds.at'))->dateTime('d.m.Y H:i', 'Europe/Istanbul')->sortable(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRefunds::route('/')];
    }
}
