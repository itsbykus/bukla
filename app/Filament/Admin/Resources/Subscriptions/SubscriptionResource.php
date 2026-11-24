<?php

namespace App\Filament\Admin\Resources\Subscriptions;

use App\Enums\SubscriptionStatus;
use App\Filament\Admin\Resources\Subscriptions\Pages\ListSubscriptions;
use App\Models\Subscription;
use App\Tenancy\TenantScope;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** "Abonelikler" (spec §12): every tenant's Bukla plan subscription, read only. */
class SubscriptionResource extends Resource
{
    protected static ?string $model = Subscription::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static ?int $navigationSort = 12;

    public static function getNavigationGroup(): ?string
    {
        return __('admin.nav.payments');
    }

    public static function getModelLabel(): string
    {
        return __('admin.subscriptions.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.subscriptions.plural_label');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScope(TenantScope::class)->with('tenant:id,name');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('tenant.name')->label(__('admin.orders.tenant'))->searchable(),
                TextColumn::make('plan_code')->label(__('admin.tenants.plan'))->badge(),
                TextColumn::make('interval')->label(__('admin.subscriptions.interval'))->formatStateUsing(fn ($state) => __("admin.subscriptions.intervals.{$state->value}")),
                TextColumn::make('status')->label(__('admin.subscriptions.status'))->badge()
                    ->formatStateUsing(fn (SubscriptionStatus $state) => __("admin.subscriptions.statuses.{$state->value}"))
                    ->color(fn (SubscriptionStatus $state) => match ($state) {
                        SubscriptionStatus::Active => 'success',
                        SubscriptionStatus::PastDue => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('current_period_end')->label(__('admin.subscriptions.period_end'))->date('d.m.Y', 'Europe/Istanbul')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('admin.subscriptions.status'))
                    ->options(collect(SubscriptionStatus::cases())->mapWithKeys(fn (SubscriptionStatus $s) => [$s->value => __("admin.subscriptions.statuses.{$s->value}")])->all()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListSubscriptions::route('/')];
    }
}
