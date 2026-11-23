<?php

namespace App\Filament\Esnaf\Resources\Offers\Tables;

use App\Models\Offer;
use App\Support\Money;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class OffersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')->label(__('offers.fields.name'))->searchable(),
                TextColumn::make('type')->label(__('offers.fields.type'))->badge()
                    ->formatStateUsing(fn (Offer $record) => __("offers.types.{$record->type->value}")),
                TextColumn::make('category')->label(__('offers.fields.category'))->toggleable(),
                TextColumn::make('price_minor')->label(__('offers.fields.price'))
                    ->formatStateUsing(fn (Offer $record) => Money::of($record->price_minor, $record->currency)->format(app()->getLocale())),
                TextColumn::make('duration_minutes')->label(__('offers.fields.duration'))->suffix(' '.__('offers.minutes')),
                IconColumn::make('is_active')->label(__('offers.fields.is_active'))->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }
}
