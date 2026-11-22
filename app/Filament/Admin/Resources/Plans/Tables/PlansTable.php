<?php

namespace App\Filament\Admin\Resources\Plans\Tables;

use App\Models\Plan;
use App\Support\DecimalInput;
use App\Support\Money;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PlansTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->paginated(false)
            ->columns([
                TextColumn::make('code')->label(__('plans.fields.code')),
                TextColumn::make('name')->label(__('plans.fields.name_tr'))
                    ->state(fn (Plan $record) => $record->localizedName()),
                TextColumn::make('monthly_price_minor')->label(__('plans.fields.monthly_price'))
                    ->formatStateUsing(fn (Plan $record) => Money::of($record->monthly_price_minor, $record->currency)->format(app()->getLocale())),
                TextColumn::make('commission_bps')->label(__('plans.fields.commission_percent'))
                    ->formatStateUsing(fn (int $state) => '%'.DecimalInput::percent($state)),
                TextColumn::make('staff_limit')->label(__('plans.fields.staff_limit'))
                    ->placeholder(__('plans.fields.unlimited')),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
