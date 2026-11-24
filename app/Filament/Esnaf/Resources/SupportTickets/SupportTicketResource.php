<?php

namespace App\Filament\Esnaf\Resources\SupportTickets;

use App\Filament\Esnaf\Resources\SupportTickets\Pages\ListSupportTickets;
use App\Filament\Esnaf\Resources\SupportTickets\Pages\ViewSupportTicket;
use App\Models\SupportTicket;
use App\Panel\Visibility;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** "Destek" (spec §12): tickets to the platform. The owner sees the business's tickets, staff their own. */
class SupportTicketResource extends Resource
{
    protected static ?string $model = SupportTicket::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLifebuoy;

    protected static ?int $navigationSort = 30;

    public static function getModelLabel(): string
    {
        return __('support.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('support.plural_label');
    }

    public static function getNavigationLabel(): string
    {
        return __('support.plural_label');
    }

    public static function canCreate(): bool
    {
        return false; // opened with the list page's own action (subject and first message together)
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        return Visibility::isOwner() ? $query : $query->where('user_id', auth()->id());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('subject')->label(__('support.subject'))->searchable(),
                TextColumn::make('status')->label(__('support.status'))->badge()
                    ->formatStateUsing(fn (string $state) => __("support.statuses.{$state}"))
                    ->color(fn (string $state) => match ($state) {
                        'answered' => 'success',
                        'open' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('updated_at')->label(__('support.updated_at'))->dateTime('d.m.Y H.i', fn () => Filament::getTenant()->timezone),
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
