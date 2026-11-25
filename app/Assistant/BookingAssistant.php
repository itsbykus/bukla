<?php

namespace App\Assistant;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Tenant;
use App\Panel\PanelNotifier;

/**
 * One answer to one customer message (Faz 10): the last day's messages and the new one go to the model,
 * which may call the booking tools a few rounds, then writes the reply. Bounded: tool rounds per answer and
 * answers per phone per day; past either, or on a refusal, the business takes over. Runs inside the tenant.
 */
final class BookingAssistant
{
    public function __construct(
        private readonly AssistantModel $model,
        private readonly BookingTools $tools,
    ) {}

    /** The reply to send, or null when the assistant stays quiet. */
    public function answer(AiConversation $conversation, Tenant $tenant, AiMessage $message): ?string
    {
        $replies = AiMessage::query()->where('role', 'assistant')->where('created_at', '>=', now($tenant->timezone)->startOfDay());
        if ((clone $replies)->where('ai_conversation_id', $conversation->id)->count() >= (int) config('assistant.daily_replies')) {
            $this->handOff($conversation, 'daily_limit');

            return null;
        }
        if ($replies->count() >= (int) config('assistant.tenant_daily_replies')) { // many phones writing: the business's ceiling
            $this->handOff($conversation, 'tenant_limit');

            return null;
        }

        // Up to the message being answered (a reply saved meanwhile must not end it), starting with the customer.
        $transcript = AiMessage::query()->where('ai_conversation_id', $conversation->id)->where('id', '<=', $message->id)
            ->where('created_at', '>=', now()->subDay())->latest('id')->limit((int) config('assistant.history'))->get()->reverse()
            ->filter(fn (AiMessage $m) => $m->body !== '')
            ->map(fn (AiMessage $m) => ['role' => $m->role, 'text' => $m->body])
            ->skipUntil(fn (array $entry) => $entry['role'] === 'customer')->values()->all();
        if ($transcript === []) {
            return null;
        }
        $system = SystemPrompt::for($tenant);
        $definitions = BookingTools::definitions();

        for ($round = 0; $round < (int) config('assistant.max_tool_rounds'); $round++) {
            $turn = $this->model->turn($system, $definitions, $transcript);
            if ($turn->stopReason === 'refusal') {
                break;
            }
            if ($turn->toolCalls === []) {
                return trim($turn->text) !== '' ? trim($turn->text) : null;
            }
            $transcript[] = ['role' => 'model', 'raw' => $turn->raw];
            $transcript[] = ['role' => 'tool_results', 'results' => array_map(
                fn (array $call) => ['id' => $call['id']] + $this->tools->run($call['name'], $call['input'], $conversation, $tenant),
                $turn->toolCalls,
            )];
        }

        $this->handOff($conversation, 'assistant_stopped');

        return __('assistant.fallback', [], $tenant->locale);
    }

    public function handOff(AiConversation $conversation, string $reason): void
    {
        if (! $conversation->fresh()?->isPaused()) {
            $conversation->update(['paused_until' => now()->addHours((int) config('assistant.pause_hours'))]);
            PanelNotifier::customerWrote($conversation, __("assistant.reasons.{$reason}"));
        }
    }
}
