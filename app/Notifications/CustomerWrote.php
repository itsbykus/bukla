<?php

namespace App\Notifications;

use App\Filament\Esnaf\Pages\WhatsAppSettings;
use App\Models\AiConversation;
use App\Models\Customer;
use App\Models\Tenant;

/** "Müşteri WhatsApp'tan yazdı" · "+90 532 …: wants to move tomorrow's appointment" (Faz 10 hand-off). */
class CustomerWrote extends PanelNotification
{
    public function __construct(public readonly int $conversationId, public readonly string $summary, string $tenantId)
    {
        parent::__construct($tenantId);
    }

    protected function content(Tenant $tenant): array
    {
        $conversation = AiConversation::query()->findOrFail($this->conversationId);
        $customer = Customer::query()->where('phone', $conversation->phone)->first();

        return array_filter([
            'title' => __('panel.notifications.customer_wrote'),
            'body' => trim(($customer->name ?? $conversation->phone).': '.$this->summary, ': '),
            'url' => WhatsAppSettings::getUrl(panel: 'esnaf', tenant: $tenant),
            'customer_id' => $customer?->id,
        ], fn ($v) => $v !== null);
    }
}
