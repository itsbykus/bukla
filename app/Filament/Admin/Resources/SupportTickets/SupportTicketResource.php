<?php

namespace App\Filament\Admin\Resources\SupportTickets;

use App\Filament\Admin\Resources\SupportTickets\Pages\ListSupportTickets;
use App\Filament\Admin\Resources\SupportTickets\Pages\ViewSupportTicket;
use App\Models\SupportTicket;
use App\Tenancy\TenantScope;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** "Destek talepleri" (spec §12): every tenant's tickets; "open" ones wait for us. The admin panel bypasses RLS. */
class SupportTicketResource extends Resource
{
    protected static ?string $model = SupportTicket::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLifebuoy;

    protected static ?int $navigationSort = 15;

    public static function getModelLabel(): string
    {
        return __('support.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.support.plural_label');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $open = self::getEloquentQuery()->where('status', 'open')->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScope(TenantScope::class)->with('tenant:id,name', 'user:id,email');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('tenant.name')->label(__('support.tenant'))->searchable(),
                TextColumn::make('subject')->label(__('support.subject'))->searchable(),
                TextColumn::make('user.email')->label(__('support.opened_by'))->placeholder('-'),
                TextColumn::make('status')->label(__('support.status'))->badge()
                    ->formatStateUsing(fn (string $state) => __("support.statuses.{$state}"))
                    ->color(fn (string $state) => $state === 'open' ? 'warning' : 'gray'),
                TextColumn::make('updated_at')->label(__('support.updated_at'))->dateTime('d.m.Y H.i', 'Europe/Istanbul')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('support.status'))
                    ->options(collect(['open', 'answered', 'closed'])->mapWithKeys(fn (string $s) => [$s => __("support.statuses.{$s}")])->all()),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSupportTickets::route('/'),
            'view' => ViewSupportTicket::route('/{record}'),
        ];
    }
}
