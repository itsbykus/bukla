<?php

namespace App\Filament\Admin\Resources\DataRequests;

use App\Filament\Admin\Resources\DataRequests\Pages\ListDataRequests;
use App\Models\DataRequest;
use App\Tenancy\TenantScope;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every tenant's KVKK requests, read only: the platform (data processor) watches for requests a
 * tenant leaves past the legal deadline. The customer is shown by id only. The admin panel bypasses RLS.
 */
class DataRequestResource extends Resource
{
    protected static ?string $model = DataRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldExclamation;

    protected static ?int $navigationSort = 30;

    public static function getModelLabel(): string
    {
        return __('kvkk.panel.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('kvkk.panel.plural_label');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScope(TenantScope::class)->with('tenant:id,name,slug');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('requested_at')
            ->columns([
                TextColumn::make('tenant.name')->label(__('kvkk.panel.tenant'))->searchable(),
                TextColumn::make('customer_id')->label(__('kvkk.panel.customer_id')),
                TextColumn::make('requested_at')->label(__('kvkk.panel.requested_at'))->date('d.m.Y', 'Europe/Istanbul'),
                TextColumn::make('due')->label(__('kvkk.panel.due'))
                    ->state(fn (DataRequest $record) => $record->dueAt()->setTimezone('Europe/Istanbul')->format('d.m.Y'))
                    ->color(fn (DataRequest $record) => $record->isOverdue() ? 'danger' : null),
                TextColumn::make('status')->label(__('kvkk.panel.status'))->badge()
                    ->formatStateUsing(fn (string $state) => __("kvkk.statuses.{$state}")),
            ])
            ->filters([
                Filter::make('overdue')->label(__('kvkk.panel.overdue'))->query(fn (Builder $query) => $query->overdue()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListDataRequests::route('/')];
    }
}
