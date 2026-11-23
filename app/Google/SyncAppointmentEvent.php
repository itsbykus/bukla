<?php

namespace App\Google;

use App\Enums\AppointmentStatus;
use App\Enums\LocationMode;
use App\Models\Appointment;
use App\Models\GoogleConnection;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Mirrors one appointment into its staff member's Google Calendar (spec §8): a confirmed booking is
 * written (with a Meet link when it is online), a moved one updated, a cancelled one deleted.
 * Carries ids only. A refused token disconnects the calendar; the booking itself is never affected.
 */
class SyncAppointmentEvent implements ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(public readonly int $appointmentId, public readonly string $tenantId) {}

    public function handle(GoogleCalendar $calendar, CurrentTenant $current): void
    {
        $current->run(Tenant::query()->findOrFail($this->tenantId), function () use ($calendar) {
            $appointment = Appointment::query()->with(['customer', 'offer'])->find($this->appointmentId);
            $connection = $appointment ? GoogleConnection::query()->where('staff_member_id', $appointment->staff_member_id)->where('status', 'connected')->first() : null;
            if ($connection === null) {
                return;
            }

            try {
                if ($appointment->status === AppointmentStatus::Confirmed) {
                    $event = $calendar->upsertEvent($connection->refresh_token, $appointment->google_event_id, [
                        'summary' => ($appointment->booked_name ?: $appointment->customer->name).' · '.$appointment->offer->name,
                        'start' => $appointment->starts_at, 'end' => $appointment->ends_at,
                        'meet' => $appointment->location === LocationMode::Online,
                    ]);
                    $appointment->forceFill(['google_event_id' => $event['id'], 'meeting_url' => $event['meet_url'] ?? $appointment->meeting_url])->saveQuietly();
                } elseif ($appointment->google_event_id !== null) {
                    $calendar->deleteEvent($connection->refresh_token, $appointment->google_event_id);
                    $appointment->forceFill(['google_event_id' => null])->saveQuietly();
                }
            } catch (GoogleError $e) {
                $e->isRevoked() ? $connection->markRevoked() : report($e);
            }
        });
    }
}
