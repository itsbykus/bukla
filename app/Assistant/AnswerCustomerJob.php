<?php

namespace App\Assistant;

use App\Models\AiMessage;
use App\Models\Tenant;
use App\Models\WhatsAppConnection;
use App\Tenancy\CurrentTenant;
use App\WhatsApp\WhatsAppError;
use App\WhatsApp\WhatsAppGateway;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;

/** Answers one customer message with the booking assistant. Carries ids only (a queued job has no tenant). */
final class AnswerCustomerJob implements ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 30;

    public function __construct(public readonly string $tenantId, public readonly int $messageId) {}

    public function handle(BookingAssistant $assistant, WhatsAppGateway $gateway, CurrentTenant $current): void
    {
        $tenant = Tenant::query()->find($this->tenantId);
        if ($tenant === null) {
            return;
        }

        $current->run($tenant, function () use ($tenant, $assistant, $gateway) {
            $message = AiMessage::query()->with('conversation')->find($this->messageId);
            $connection = WhatsAppConnection::query()->first();
            $conversation = $message?->conversation;
            if ($conversation === null || $conversation->isPaused() || ! $connection?->isConnected() || ! $connection->ai_enabled) {
                return;
            }
            // Answer only the newest message: a burst of messages gets one reply.
            if (AiMessage::query()->where('ai_conversation_id', $conversation->id)->where('role', 'customer')->where('id', '>', $message->id)->exists()) {
                return;
            }

            $reply = $message->body === '' ? __('assistant.text_only', [], $tenant->locale) : $assistant->answer($conversation, $tenant);
            if ($reply === null) {
                return;
            }

            try {
                $id = $gateway->sendText($connection->phone_number_id, (string) $connection->access_token, $conversation->phone, mb_substr($reply, 0, 4000));
            } catch (WhatsAppError $e) {
                report($e);

                return;
            }
            AiMessage::create(['ai_conversation_id' => $conversation->id, 'wa_message_id' => $id ?: null, 'role' => 'assistant', 'body' => $reply]);
        });
    }
}
