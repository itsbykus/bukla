<?php

namespace App\Invoicing;

use App\Models\InvoiceConnection;
use App\Models\Order;
use App\Models\Tenant;
use Ramsey\Uuid\Uuid;

/** What one order's e-arşiv says, independent of the provider. Prices in Bukla are VAT included. */
final readonly class InvoiceDraft
{
    public function __construct(
        public string $externalKey,
        public string $issueDate,
        public string $contactName,
        public ?string $contactEmail,
        public ?string $contactPhone,
        public string $lineDescription,
        public string $netUnitPrice,
        public int $vatRate,
        public string $description,
        public string $saleUrl,
        public string $paymentPlatform,
    ) {}

    /** Build inside the order's tenant. */
    public static function for(Order $order, InvoiceConnection $connection): self
    {
        $tenant = Tenant::query()->findOrFail($order->tenant_id);
        $order->loadMissing(['offer', 'customer', 'appointment']);
        $line = $order->offer->name;
        if ($order->appointment !== null) {
            $at = $order->appointment->starts_at->setTimezone($tenant->timezone)->locale($tenant->locale);
            $line .= ' · '.$at->localFormat('day').' '.$at->localFormat('time');
        }

        return new self(
            externalKey: Uuid::uuid5(Uuid::NAMESPACE_URL, "bukla:order:{$order->id}")->toString(),
            issueDate: $order->paid_at->setTimezone($tenant->timezone)->format('Y-m-d'),
            contactName: (string) ($order->customer->name ?: '-'),
            contactEmail: $order->customer->email ?: null,
            contactPhone: $order->customer->phone ?: null,
            lineDescription: mb_substr($line, 0, 250),
            netUnitPrice: self::netUnitPrice($order->amount_minor, $connection->vat_rate),
            vatRate: $connection->vat_rate,
            description: "Bukla sipariş {$order->id}",
            saleUrl: route('public.bio', ['slug' => $tenant->slug]),
            paymentPlatform: $order->provider === 'paytr' ? 'PayTR' : 'iyzico',
        );
    }

    /** "375.0000": the price before VAT with four decimals, so the provider's total adds back up to what was paid. */
    public static function netUnitPrice(int $grossMinor, int $vatRate): string
    {
        return number_format($grossMinor / 100 / (1 + $vatRate / 100), 4, '.', '');
    }
}
