<?php

namespace App\Messaging;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The e-mail fallback: the same text the WhatsApp template would carry (sent from inside a queued job). */
final class CustomerMessageMail extends Mailable
{
    public function __construct(public string $subjectLine, public string $text, public string $seller) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        // Plain text only: names typed by people can never turn into links or HTML.
        return new Content(text: 'mail.customer-message-text', with: ['text' => $this->text, 'seller' => $this->seller]);
    }
}
