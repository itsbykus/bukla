<?php

namespace App\Filament\Esnaf\Resources\Customers\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Encrypted notes (spec §5): added, never edited or deleted. The customer is already visible to this user. */
class NotesRelationManager extends RelationManager
{
    protected static string $relationship = 'notes';

    protected static function getModelLabel(): ?string
    {
        return __('customers.notes.model');
    }

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('customers.notes.title');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Textarea::make('body')->label(__('customers.notes.body'))->required()->maxLength(5000)->rows(4)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        $tz = Filament::getTenant()->timezone;

        return $table
            ->emptyStateHeading(__('customers.notes.empty'))->emptyStateDescription(null)
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('body')->label(__('customers.notes.body'))->wrap(),
                TextColumn::make('user.name')->label(__('customers.notes.author'))->placeholder('—'),
                TextColumn::make('created_at')->label(__('customers.notes.when'))
                    ->formatStateUsing(fn ($state) => $state->setTimezone($tz)->format('d.m.Y H.i')),
            ])
            ->headerActions([
                CreateAction::make()->label(__('customers.notes.add'))
                    ->mutateDataUsing(fn (array $data) => $data + ['user_id' => auth()->id()]),
            ]);
    }
}
