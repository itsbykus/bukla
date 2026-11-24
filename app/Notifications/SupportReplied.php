<?php

namespace App\Notifications;

use App\Filament\Esnaf\Resources\SupportTickets\Pages\ViewSupportTicket;
use App\Models\SupportTicket;
use App\Models\Tenant;

/** "Destek yanıtı" · the ticket's subject: the platform answered. */
class SupportReplied extends PanelNotification
{
    public function __construct(public readonly int $ticketId, string $tenantId)
    {
        parent::__construct($tenantId);
    }

    protected function content(Tenant $tenant): array
    {
        $ticket = SupportTicket::query()->findOrFail($this->ticketId);

        return [
            'title' => __('support.notification_title', [], $tenant->locale),
            'body' => $ticket->subject,
            'url' => ViewSupportTicket::getUrl(['record' => $ticket], panel: 'esnaf', tenant: $tenant),
        ];
    }
}
