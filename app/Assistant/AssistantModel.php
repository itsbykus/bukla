<?php

namespace App\Assistant;

/**
 * The language model behind the booking assistant, independent of the provider. The transcript holds
 * ['role' => 'customer'|'assistant', 'text'] (earlier messages), ['role' => 'model', 'raw'] (this turn's
 * model reply, as it came) and ['role' => 'tool_results', 'results' => list<{id, content, isError}>].
 * May throw AssistantError.
 *
 * @phpstan-type Tool array{name: string, description: string, schema: array<string, mixed>}
 */
interface AssistantModel
{
    /**
     * @param  list<string>  $system  the stable part first (cached), then what changes (the clock)
     * @param  list<Tool>  $tools
     */
    public function turn(array $system, array $tools, array $transcript): AssistantTurn;
}
