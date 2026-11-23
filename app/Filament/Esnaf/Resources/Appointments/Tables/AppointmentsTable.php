<?php

namespace App\Filament\Esnaf\Resources\Appointments\Tables;

use App\Booking\CancelAppointment;
use App\Booking\CancellationNotAllowed;
use App\Enums\AppointmentStatus;
use App\Enums\OrderStatus;
use App\Models\Appointment;
use App\Models\Order;
use App\Payments\PaymentProviderError;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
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
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['order', 'customer', 'offer', 'staffMember']))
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
                TextColumn::make('payment')->label(__('appointments.fields.payment'))
                    ->state(fn (Appointment $record) => self::paymentLabel($record)),
                TextColumn::make('meeting')->label(__('appointments.fields.meeting'))
                    ->state(fn (Appointment $record) => $record->meetingUrl() ? __('appointments.join') : null)
                    ->url(fn (Appointment $record) => $record->meetingUrl(), shouldOpenInNewTab: true)->placeholder('—'),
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
                self::cancelAction(),
            ]);
    }

    /** Cancelling a paid appointment refunds what was paid first; a refused refund cancels nothing. */
    private static function cancelAction(): Action
    {
        $paid = fn (Appointment $record): ?Order => $record->order && in_array($record->order->status, [OrderStatus::Paid, OrderStatus::PartiallyRefunded], true)
            ? $record->order : null;

        return self::statusAction('cancel', AppointmentStatus::Cancelled, 'danger', started: false)
            ->requiresConfirmation()
            ->modalDescription(fn (Appointment $record) => ($order = $paid($record))
                ? __('appointments.cancel_refund', ['amount' => Money::of($order->amount_minor - $order->refunded_minor, $order->currency)->format(app()->getLocale())])
                : null)
            ->action(function (Appointment $record) {
                // Shared with the customer's Randevularım (Faz 4): locked, refund first, nothing on failure.
                try {
                    app(CancelAppointment::class)->handle($record, 'tenant', (string) request()->ip());
                } catch (PaymentProviderError $e) {
                    Notification::make()->danger()->title(__('appointments.refund_failed', ['message' => $e->getMessage()]))->send();
                } catch (CancellationNotAllowed) {
                    // e.g. a second click after the first one went through (Faz 3 M2).
                    Notification::make()->warning()->title(__('appointments.cannot_cancel'))->send();
                }
            });
    }

    private static function paymentLabel(Appointment $record): string
    {
        if ($record->customerPackage) {
            return __('appointments.payment.package', ['used' => $record->customerPackage->sessions_used, 'total' => $record->customerPackage->sessions_total]);
        }
        $order = $record->order;
        $amount = fn (int $minor) => Money::of($minor, $order->currency)->format(app()->getLocale());

        return match ($order?->status) {
            null => __('appointments.payment.at_shop'),
            OrderStatus::Paid => $order->amount_minor < $order->total_minor
                ? __('appointments.payment.deposit_paid', ['amount' => $amount($order->amount_minor)])
                : __('appointments.payment.paid', ['amount' => $amount($order->amount_minor)]),
            OrderStatus::PartiallyRefunded, OrderStatus::Refunded => __('appointments.payment.refunded', ['amount' => $amount($order->refunded_minor)]),
            OrderStatus::Pending => __('appointments.payment.pending'),
            OrderStatus::RefundPending => __('appointments.payment.refund_pending'),
            OrderStatus::Failed, OrderStatus::Expired => __('appointments.payment.not_paid'),
        };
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
