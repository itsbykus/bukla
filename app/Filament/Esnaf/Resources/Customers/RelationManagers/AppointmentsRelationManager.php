<?php

namespace App\Filament\Esnaf\Resources\Customers\RelationManagers;

use App\Enums\AppointmentStatus;
use App\Panel\Visibility;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A customer's booking history (read-only). */
class AppointmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'appointments';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('appointments.plural_label');
    }

    public function table(Table $table): Table
    {
        $tz = Filament::getTenant()->timezone;

        return $table
            ->modifyQueryUsing(fn (Builder $query) => Visibility::appointments($query))
            ->defaultSort('starts_at', 'desc')
            ->columns([
                TextColumn::make('starts_at')->label(__('appointments.fields.when'))
                    ->formatStateUsing(fn (CarbonImmutable $state) => $state->setTimezone($tz)->format('d.m.Y H.i')),
                TextColumn::make('offer.name')->label(__('appointments.fields.offer')),
                TextColumn::make('staffMember.name')->label(__('appointments.fields.staff')),
                TextColumn::make('status')->label(__('appointments.fields.status'))->badge()
                    ->formatStateUsing(fn (AppointmentStatus $state) => __("appointments.statuses.{$state->value}")),
            ]);
    }
}
