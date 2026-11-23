<?php

namespace App\Filament\Esnaf\Resources\Customers\Tables;

use App\Enums\AppointmentStatus;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CustomersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(__('customers.fields.name'))->searchable()->sortable(),
                TextColumn::make('phone')->label(__('customers.fields.phone'))->searchable(),
                TextColumn::make('appointments_count')->counts('appointments')->label(__('customers.fields.appointments'))->sortable(),
                // spec §8: the esnaf sees who tends not to come.
                TextColumn::make('no_shows_count')->label(__('customers.fields.no_shows'))->sortable()
                    ->counts(['appointments as no_shows_count' => fn (Builder $q) => $q->where('status', AppointmentStatus::NoShow)]),
            ])
            ->recordActions([EditAction::make()]);
    }
}
