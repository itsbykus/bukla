<?php

namespace App\Filament\Esnaf\Resources\Appointments;

use App\Filament\Esnaf\Resources\Appointments\Pages\CreateAppointment;
use App\Filament\Esnaf\Resources\Appointments\Pages\ListAppointments;
use App\Filament\Esnaf\Resources\Appointments\Schemas\AppointmentForm;
use App\Filament\Esnaf\Resources\Appointments\Tables\AppointmentsTable;
use App\Models\Appointment;
use App\Panel\Visibility;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Bookings. Created from the public page or entered here (phone bookings); not edited, only moved through statuses. */
class AppointmentResource extends Resource
{
    protected static ?string $model = Appointment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('appointments.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('appointments.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return AppointmentForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AppointmentsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAppointments::route('/'),
            'create' => CreateAppointment::route('/create'),
        ];
    }

    /** Staff see only their own (spec §5); the owner sees everything. */
    public static function getEloquentQuery(): Builder
    {
        return Visibility::appointments(parent::getEloquentQuery());
    }
}
