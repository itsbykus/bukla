<?php

namespace App\Mail;

use App\Models\Order;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The bought file's download link by e-mail (spec §7 step 6). WhatsApp delivery comes in Faz 5.
 * Keeps ids, not models: a queued job starts without a tenant, so tenant rows can only be read
 * inside CurrentTenant::run() (SerializesModels would look them up outside it and find nothing).
 */
final class DigitalDelivery extends Mailable implements ShouldQueue
{
    use Queueable;

    public string $orderId;

    public string $tenantId;

    public function __construct(Order $order, Tenant $tenant)
    {
        $this->orderId = $order->id;
        $this->tenantId = $tenant->id;
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return $this->inTenant(fn (Tenant $tenant, Order $order) => new Envelope(
            subject: __('mail.digital.subject', ['product' => $order->offer->name]),
        ));
    }

    public function content(): Content
    {
        return $this->inTenant(fn (Tenant $tenant, Order $order) => new Content(
            markdown: 'mail.digital-delivery',
            with: [
                'product' => $order->offer->name,
                'seller' => $tenant->name,
                'url' => $order->downloadUrl(),
                'hours' => config('bukla.download_link_hours'),
                'myBookingsUrl' => $order->customer->myBookingsUrl($tenant),
            ],
        ));
    }

    /**
     * @template T
     *
     * @param  callable(Tenant, Order): T  $callback
     * @return T
     */
    private function inTenant(callable $callback): mixed
    {
        $tenant = Tenant::query()->findOrFail($this->tenantId);

        return app(CurrentTenant::class)->run($tenant, fn () => $callback($tenant, Order::query()->with('offer', 'customer')->findOrFail($this->orderId)));
    }
}
