<?php

namespace App\Notifications;

use App\Filament\Esnaf\Resources\Appointments\AppointmentResource;
use App\Models\Appointment;
use App\Models\Tenant;

/** "Yeni randevu" · "Zeynep Kaya, Saç kesimi, 25 Kasım 14.00" */
class NewAppointment extends PanelNotification
{
    public function __construct(public readonly int $appointmentId, string $tenantId)
    {
        parent::__construct($tenantId);
    }

    protected function content(Tenant $tenant): array
    {
        $appointment = Appointment::query()->with(['customer', 'offer'])->findOrFail($this->appointmentId);
        $local = $appointment->starts_at->setTimezone($tenant->timezone)->locale($tenant->locale);

        return [
            'title' => __('panel.notifications.new_appointment', [], $tenant->locale),
            'body' => implode(', ', [
                $appointment->booked_name ?: $appointment->customer->name,
                $appointment->offer->name,
                $local->translatedFormat('j F').' '.$local->localFormat('time'),
            ]),
            'url' => AppointmentResource::getUrl('index', panel: 'esnaf', tenant: $tenant),
            'customer_id' => $appointment->customer_id,
        ];
    }
}
