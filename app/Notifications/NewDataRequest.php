<?php

namespace App\Notifications;

use App\Filament\Esnaf\Resources\DataRequests\DataRequestResource;
use App\Models\DataRequest;
use App\Models\Tenant;

/** "Yeni KVKK talebi" · "Zeynep Kaya verilerinin silinmesini istedi": answered within config('legal.request_days'). */
class NewDataRequest extends PanelNotification
{
    public function __construct(public readonly int $requestId, string $tenantId)
    {
        parent::__construct($tenantId);
    }

    protected function content(Tenant $tenant): array
    {
        $request = DataRequest::query()->with('customer')->findOrFail($this->requestId);

        return [
            'title' => __('kvkk.panel.notification_title', [], $tenant->locale),
            'body' => __('kvkk.panel.notification_body', ['name' => $request->customer->name, 'days' => config('legal.request_days')], $tenant->locale),
            'url' => DataRequestResource::getUrl(panel: 'esnaf', tenant: $tenant),
            'customer_id' => $request->customer_id,
        ];
    }
}
