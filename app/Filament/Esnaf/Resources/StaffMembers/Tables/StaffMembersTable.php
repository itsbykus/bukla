<?php

namespace App\Filament\Esnaf\Resources\StaffMembers\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class StaffMembersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')->label(__('staff.fields.name'))->searchable(),
                IconColumn::make('is_active')->label(__('staff.fields.is_active'))->boolean(),
                TextColumn::make('working_hours_count')->counts('workingHours')->label(__('staff.fields.ranges')),
            ])
            ->recordActions([EditAction::make()]);
    }
}
