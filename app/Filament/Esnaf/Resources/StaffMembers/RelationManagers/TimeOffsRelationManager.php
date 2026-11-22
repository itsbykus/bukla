<?php

namespace App\Filament\Esnaf\Resources\StaffMembers\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Days off / blocked hours of a staff member. Entered and shown in the tenant's timezone. */
class TimeOffsRelationManager extends RelationManager
{
    protected static string $relationship = 'timeOffs';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('staff.sections.time_offs');
    }

    public function form(Schema $schema): Schema
    {
        $tz = $this->getOwnerRecord()->tenant->timezone;

        return $schema->components([
            DateTimePicker::make('starts_at')->label(__('staff.fields.off_from'))->required()->seconds(false)->timezone($tz),
            DateTimePicker::make('ends_at')->label(__('staff.fields.off_until'))->required()->seconds(false)->timezone($tz)->after('starts_at'),
            TextInput::make('reason')->label(__('staff.fields.reason'))->maxLength(120),
        ]);
    }

    public function table(Table $table): Table
    {
        $tz = $this->getOwnerRecord()->tenant->timezone;

        return $table
            ->defaultSort('starts_at', 'desc')
            ->columns([
                TextColumn::make('starts_at')->label(__('staff.fields.off_from'))->dateTime('d.m.Y H:i', $tz),
                TextColumn::make('ends_at')->label(__('staff.fields.off_until'))->dateTime('d.m.Y H:i', $tz),
                TextColumn::make('reason')->label(__('staff.fields.reason')),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([DeleteAction::make()]);
    }
}
