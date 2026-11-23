<?php

namespace App\Messaging;

use App\Enums\AppointmentStatus;
use App\Google\SyncAppointmentEvent;
use App\Models\Appointment;
use App\Models\CustomerPackage;
use App\Models\GoogleConnection;
use App\Models\Tenant;
use App\Panel\PanelNotifier;

/**
 * The one place appointment messages come from (spec §9): the booking sheet, the payment
 * return, the panel and "Randevularım" all just change the appointment. A payment hold that
 * expires (or a lost or mismatched payment) is not a booking the customer has, so it stays silent.
 */
final class AppointmentObserver
{
    private const TOLD_REASONS = ['tenant', 'customer'];

    public function created(Appointment $appointment): void
    {
        self::syncCalendar($appointment, $appointment->status === AppointmentStatus::Confirmed);
        if ($appointment->status === AppointmentStatus::Confirmed) {
            $this->send(MessageKind::Confirmation, $appointment, "confirmation:{$appointment->id}");
            PanelNotifier::appointmentConfirmed($appointment);
        }
    }

    public function updated(Appointment $appointment): void
    {
        self::syncCalendar($appointment, $appointment->wasChanged('status')
            || ($appointment->status === AppointmentStatus::Confirmed && $appointment->wasChanged(['starts_at', 'staff_member_id'])));
        if ($appointment->wasChanged('status') && $appointment->status === AppointmentStatus::Confirmed) {
            $this->send(MessageKind::Confirmation, $appointment, "confirmation:{$appointment->id}");
            PanelNotifier::appointmentConfirmed($appointment);
        } elseif ($appointment->status === AppointmentStatus::Confirmed && $appointment->wasChanged('starts_at')) {
            $this->send(MessageKind::Rescheduled, $appointment, "rescheduled:{$appointment->id}:{$appointment->starts_at->getTimestamp()}");
        }

        if ($appointment->wasChanged('status') && $appointment->status === AppointmentStatus::Completed && $appointment->customer_package_id !== null) {
            self::sendBalance($appointment);
        }

        if ($appointment->wasChanged('status') && $appointment->status === AppointmentStatus::Cancelled
            && in_array($appointment->cancellation_reason, self::TOLD_REASONS, true)) {
            $this->send(MessageKind::Cancelled, $appointment, "cancelled:{$appointment->id}", withLink: false);
        }
    }

    /** Google Calendar (Faz 7): only for staff with a connected calendar. */
    private static function syncCalendar(Appointment $appointment, bool $changed): void
    {
        if ($changed && GoogleConnection::query()->where('staff_member_id', $appointment->staff_member_id)->where('status', 'connected')->exists()) {
            SyncAppointmentEvent::dispatch($appointment->id, (string) $appointment->tenant_id);
        }
    }

    /** "N seans kaldı" after a session from a package (spec §9). Unlimited memberships have nothing to count. */
    private static function sendBalance(Appointment $appointment): void
    {
        $balance = CustomerPackage::query()->with('offer')->find($appointment->customer_package_id);
        if ($balance?->remaining() === null) {
            return;
        }
        $tenant = Tenant::query()->find($appointment->tenant_id);
        $customer = $appointment->customer;

        CustomerMessenger::dispatch(MessageKind::PackageBalance, $customer, [
            (string) $customer->name, $balance->offer->name, (string) $balance->remaining(),
            $balance->expires_at->setTimezone($tenant->timezone)->locale($tenant->locale)->translatedFormat('j F Y'),
        ], $appointment, null, "balance:{$appointment->id}");
    }

    /** Also used by the reminder job. */
    public static function send(MessageKind $kind, Appointment $appointment, string $dedupeKey, bool $withLink = true): void
    {
        $tenant = Tenant::query()->find($appointment->tenant_id);
        $customer = $appointment->customer;
        $local = $appointment->starts_at->setTimezone($tenant->timezone)->locale($tenant->locale);
        $params = [
            (string) ($appointment->booked_name ?: $customer->name),
            $tenant->name,
            $appointment->offer->name,
            $local->translatedFormat('j F l').' '.$local->format('H.i'),
        ];
        if ($withLink) {
            $params[] = $customer->myBookingsUrl($tenant);
        }

        CustomerMessenger::dispatch($kind, $customer, $params, $appointment, null, $dedupeKey);
    }
}
