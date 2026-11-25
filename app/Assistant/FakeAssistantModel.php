<?php

namespace App\Assistant;

/** Tests and local development: answers from a script, records what it was asked. */
final class FakeAssistantModel implements AssistantModel
{
    /** @var list<AssistantTurn|callable(array): AssistantTurn> */
    private array $script = [];

    /** @var list<array{system: string, tools: array, transcript: array}> */
    private array $calls = [];

    /** @param list<AssistantTurn|callable(array): AssistantTurn> $turns answered in order; a callable gets the transcript */
    public function script(array $turns): void
    {
        $this->script = array_merge($this->script, $turns);
    }

    /** @return list<array{system: string, tools: array, transcript: array}> */
    public function calls(): array
    {
        return $this->calls;
    }

    public function turn(string $system, array $tools, array $transcript): AssistantTurn
    {
        $this->calls[] = compact('system', 'tools', 'transcript');
        $next = array_shift($this->script) ?? new AssistantTurn('end_turn', 'Merhaba! Size nasıl yardımcı olabilirim?');

        return is_callable($next) ? $next($transcript) : $next;
    }
}
