<?php

namespace App\Filament\Esnaf\Resources\Customers\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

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
            ])
            ->recordActions([EditAction::make()]);
    }
}
