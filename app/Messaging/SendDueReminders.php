<?php

namespace App\Messaging;

use App\Enums\AppointmentStatus;
use App\Enums\TenantStatus;
use App\Models\Appointment;
use App\Models\CustomerMessage;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Reminders at the tenant's chosen hours before the appointment (spec §9). Runs every
 * WINDOW_MINUTES; each run takes the appointments that come due in that window. The dedupe key
 * holds the start time, so a moved appointment is reminded again for its new time, but never twice.
 */
final class SendDueReminders
{
    public const WINDOW_MINUTES = 10;

    public function __construct(private readonly CurrentTenant $current) {}

    public function handle(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $sent = 0;

        Tenant::query()->where('status', TenantStatus::Active)->select('id')->each(function (Tenant $tenant) use ($now, &$sent) {
            try {
                $sent += $this->current->run($tenant, fn () => $this->inCurrentTenant(Tenant::query()->findOrFail($tenant->id), $now));
            } catch (Throwable $e) {
                report($e); // one tenant must not stop the others
            }
        });

        return $sent;
    }

    private function inCurrentTenant(Tenant $tenant, CarbonImmutable $now): int
    {
        $sent = 0;
        foreach ((array) $tenant->reminder_hours as $hours) {
            $hours = (int) $hours;
            $due = Appointment::query()->with('customer', 'offer')
                ->where('status', AppointmentStatus::Confirmed)
                ->where('starts_at', '>', $now->addHours($hours)->subMinutes(self::WINDOW_MINUTES))
                ->where('starts_at', '<=', $now->addHours($hours))
                ->get();

            foreach ($due as $appointment) {
                $key = "reminder:{$appointment->id}:{$hours}:{$appointment->starts_at->getTimestamp()}";
                if (CustomerMessage::query()->where('dedupe_key', $key)->exists()) {
                    continue; // the queued job would skip it too; this keeps the count honest
                }
                AppointmentObserver::send(MessageKind::Reminder, $appointment, $key);
                $sent++;
            }
        }

        return $sent;
    }
}
