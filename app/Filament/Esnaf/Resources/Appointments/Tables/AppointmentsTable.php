<?php

namespace App\Filament\Esnaf\Resources\Appointments\Tables;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AppointmentsTable
{
    public static function configure(Table $table): Table
    {
        $tz = fn () => Filament::getTenant()->timezone;

        return $table
            ->defaultSort('starts_at')
            ->columns([
                TextColumn::make('starts_at')->label(__('appointments.fields.when'))->sortable()
                    ->formatStateUsing(fn (CarbonImmutable $state) => $state->setTimezone($tz())->format('d.m.Y H.i')),
                TextColumn::make('customer.name')->label(__('appointments.fields.customer'))
                    ->description(fn (Appointment $record) => $record->customer?->phone)->searchable(),
                TextColumn::make('offer.name')->label(__('appointments.fields.offer')),
                TextColumn::make('staffMember.name')->label(__('appointments.fields.staff')),
                TextColumn::make('status')->label(__('appointments.fields.status'))->badge()
                    ->formatStateUsing(fn (AppointmentStatus $state) => __("appointments.statuses.{$state->value}"))
                    ->color(fn (AppointmentStatus $state) => match ($state) {
                        AppointmentStatus::Cancelled, AppointmentStatus::NoShow => 'danger',
                        AppointmentStatus::PendingPayment => 'warning',
                        default => 'primary',
                    }),
            ])
            ->filters([
                Filter::make('upcoming')->label(__('appointments.filters.upcoming'))->default()
                    ->query(fn (Builder $query) => $query->where('starts_at', '>=', CarbonImmutable::now($tz())->startOfDay()->utc())),
                SelectFilter::make('staff_member_id')->label(__('appointments.fields.staff'))->relationship('staffMember', 'name'),
                SelectFilter::make('status')->label(__('appointments.fields.status'))->options(
                    collect(AppointmentStatus::cases())->mapWithKeys(fn (AppointmentStatus $s) => [$s->value => __("appointments.statuses.{$s->value}")])
                ),
            ])
            ->recordActions([
                self::statusAction('no_show', AppointmentStatus::NoShow, 'danger', started: true),
                self::statusAction('complete', AppointmentStatus::Completed, 'primary', started: true),
                self::statusAction('cancel', AppointmentStatus::Cancelled, 'danger', started: false)->requiresConfirmation(),
            ]);
    }

    /** Only confirmed appointments move on; "no-show"/"completed" once they have started, "cancel" before. */
    private static function statusAction(string $name, AppointmentStatus $to, string $color, bool $started): Action
    {
        return Action::make($name)
            ->label(__("appointments.actions.{$name}"))
            ->color($color)
            ->visible(fn (Appointment $record) => $record->status === AppointmentStatus::Confirmed
                && ($started ? $record->starts_at->lte(now()) : $record->starts_at->gt(now())))
            ->action(fn (Appointment $record) => $record->update(['status' => $to]));
    }
}
