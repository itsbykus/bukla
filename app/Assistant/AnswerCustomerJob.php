<?php

namespace App\Assistant;

use App\Billing\Entitlements;
use App\Enums\Feature;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Tenant;
use App\Models\WhatsAppConnection;
use App\Tenancy\CurrentTenant;
use App\WhatsApp\WhatsAppError;
use App\WhatsApp\WhatsAppGateway;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

/**
 * Answers one customer message with the booking assistant. Carries ids only (a queued job has no tenant).
 * One try: a retry could book a second time or contradict a booking it already made; a run that fails
 * tells the customer the business will reply and hands the conversation over. One run per conversation.
 */
final class AnswerCustomerJob implements ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 1;

    /** Below the database queue's retry_after (90 s). */
    public int $timeout = 80;

    public function __construct(public readonly string $tenantId, public readonly int $messageId, public readonly int $conversationId) {}

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("assistant:{$this->conversationId}"))->releaseAfter(10)->expireAfter(120)];
    }

    public function handle(BookingAssistant $assistant, WhatsAppGateway $gateway, Entitlements $entitlements): void
    {
        $this->inTenant(function (Tenant $tenant, AiConversation $conversation, WhatsAppConnection $connection) use ($assistant, $gateway, $entitlements) {
            $message = AiMessage::query()->where('ai_conversation_id', $conversation->id)->find($this->messageId);
            if ($message === null || $conversation->isPaused() || ! $entitlements->can($tenant, Feature::AiWhatsappBooking)) {
                return;
            }
            // Answer only the newest message: a burst of messages gets one reply, with all of them in view.
            if (AiMessage::query()->where('ai_conversation_id', $conversation->id)->where('role', 'customer')->where('id', '>', $message->id)->exists()) {
                return;
            }

            $reply = $assistant->answer($conversation, $tenant, $message);
            if ($reply !== null) {
                $this->send($gateway, $connection, $conversation, $reply);
            }
        });
    }

    public function failed(Throwable $e): void
    {
        report($e);
        $this->inTenant(function (Tenant $tenant, AiConversation $conversation, WhatsAppConnection $connection) {
            app(BookingAssistant::class)->handOff($conversation, 'assistant_stopped');
            $this->send(app(WhatsAppGateway::class), $connection, $conversation, __('assistant.fallback', [], $tenant->locale));
        });
    }

    private function send(WhatsAppGateway $gateway, WhatsAppConnection $connection, AiConversation $conversation, string $reply): void
    {
        try {
            $id = $gateway->sendText($connection->phone_number_id, (string) $connection->access_token, $conversation->phone, mb_substr($reply, 0, 4000));
        } catch (WhatsAppError $e) {
            report($e);

            return;
        }
        AiMessage::create(['ai_conversation_id' => $conversation->id, 'wa_message_id' => $id ?: null, 'role' => 'assistant', 'body' => $reply]);
    }

    /** @param callable(Tenant, AiConversation, WhatsAppConnection): void $work */
    private function inTenant(callable $work): void
    {
        $tenant = Tenant::query()->find($this->tenantId);
        if ($tenant === null) {
            return;
        }
        app(CurrentTenant::class)->run($tenant, function () use ($tenant, $work) {
            $conversation = AiConversation::query()->find($this->conversationId);
            $connection = WhatsAppConnection::query()->first();
            if ($conversation !== null && $connection?->isConnected() && $connection->ai_enabled) {
                $work($tenant, $conversation, $connection);
            }
        });
    }
}
