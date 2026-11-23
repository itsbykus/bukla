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
use Illuminate\Queue\SerializesModels;

/** The bought file's download link by e-mail (spec §7 step 6). WhatsApp delivery comes in Faz 5. */
final class DigitalDelivery extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order, public Tenant $tenant)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.digital.subject', ['product' => $this->productName()]));
    }

    public function content(): Content
    {
        // Built when sent, inside the tenant (a queued job starts without one).
        return app(CurrentTenant::class)->run($this->tenant, fn () => new Content(
            markdown: 'mail.digital-delivery',
            with: [
                'product' => $this->productName(),
                'seller' => $this->tenant->name,
                'url' => $this->order->downloadUrl(),
                'hours' => config('bukla.download_link_hours'),
                'myBookingsUrl' => $this->order->customer->myBookingsUrl($this->tenant),
            ],
        ));
    }

    private function productName(): string
    {
        return (string) app(CurrentTenant::class)->run($this->tenant, fn () => $this->order->offer->name);
    }
}
