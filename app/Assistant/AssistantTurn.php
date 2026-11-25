<?php

namespace App\Assistant;

/** One answer of the model: its text, the tools it asked for, and the raw reply to send back as it was. */
final readonly class AssistantTurn
{
    /** @param list<array{id: string, name: string, input: array<string, mixed>}> $toolCalls */
    public function __construct(
        public string $stopReason,
        public string $text,
        public array $toolCalls = [],
        public mixed $raw = null,
    ) {}
}
