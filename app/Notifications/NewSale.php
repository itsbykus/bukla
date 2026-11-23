<?php

namespace App\Notifications;

use App\Filament\Esnaf\Pages\Earnings;
use App\Models\Order;
use App\Models\Tenant;
use App\Support\Money;

/** "Yeni satış" · "Beslenme Rehberi, ₺250": a paid order without an appointment. */
class NewSale extends PanelNotification
{
    public function __construct(public readonly string $orderId, string $tenantId)
    {
        parent::__construct($tenantId);
    }

    protected function content(Tenant $tenant): array
    {
        $order = Order::query()->with('offer')->findOrFail($this->orderId);

        return [
            'title' => __('panel.notifications.new_sale', [], $tenant->locale),
            'body' => $order->offer->name.', '.Money::of($order->amount_minor, $order->currency)->format($tenant->locale),
            'url' => Earnings::getUrl(panel: 'esnaf', tenant: $tenant),
        ];
    }
}
