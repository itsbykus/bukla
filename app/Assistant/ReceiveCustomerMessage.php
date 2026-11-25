<?php

namespace App\Assistant;

use App\Billing\Entitlements;
use App\Enums\Feature;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Tenant;
use App\Models\WhatsAppConnection;
use App\Support\PhoneNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * A customer wrote to the tenant's own number (Faz 10). Kept and answered only where the assistant is
 * on: Profesyonel, switched on, number connected. Meta may deliver a message twice: the message id is
 * unique, so the second delivery stops here. Runs inside the tenant.
 */
final class ReceiveCustomerMessage
{
    public function __construct(private readonly Entitlements $entitlements) {}

    public function handle(WhatsAppConnection $connection, Tenant $tenant, string $from, string $waMessageId, string $text): void
    {
        $phone = PhoneNumber::normalize('+'.ltrim($from, '+'));
        if ($phone === null || ! $connection->ai_enabled || ! $connection->isConnected() || ! $this->entitlements->can($tenant, Feature::AiWhatsappBooking)) {
            return;
        }

        $conversation = AiConversation::query()->createOrFirst(['phone' => $phone]); // two first messages at once
        try {
            $message = DB::transaction(fn () => AiMessage::create([
                'ai_conversation_id' => $conversation->id, 'wa_message_id' => $waMessageId, 'role' => 'customer', 'body' => mb_substr($text, 0, 2000),
            ]));
        } catch (UniqueConstraintViolationException) {
            return; // delivered twice
        }
        $conversation->update(['last_inbound_at' => now()]);

        if (! $conversation->isPaused()) {
            AnswerCustomerJob::dispatch($tenant->id, $message->id, $conversation->id);
        }
    }
}
