<?php

namespace App\Filament\Esnaf\Resources\Customers\RelationManagers;

use App\Messaging\MessageKind;
use Filament\Facades\Filament;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** What we sent this customer, on which channel, and whether it arrived (Faz 5 customer_messages). */
class MessagesRelationManager extends RelationManager
{
    protected static string $relationship = 'messages';

    protected static function getModelLabel(): ?string
    {
        return __('customers.messages.model');
    }

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('customers.messages.title');
    }

    public function table(Table $table): Table
    {
        $tz = Filament::getTenant()->timezone;

        return $table
            ->emptyStateHeading(__('customers.messages.empty'))->emptyStateDescription(null)
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('customers.notes.when'))
                    ->formatStateUsing(fn ($state) => $state->setTimezone($tz)->format('d.m.Y H.i')),
                TextColumn::make('kind')->label(__('customers.messages.kind'))
                    ->formatStateUsing(fn (MessageKind $state) => __("whatsapp.subjects.{$state->value}")),
                TextColumn::make('channel')->label(__('customers.messages.channel'))
                    ->formatStateUsing(fn (string $state) => __("customers.channels.{$state}")),
                TextColumn::make('status')->label(__('customers.messages.status'))->badge()
                    ->formatStateUsing(fn (string $state) => __("customers.message_statuses.{$state}")),
            ]);
    }
}
