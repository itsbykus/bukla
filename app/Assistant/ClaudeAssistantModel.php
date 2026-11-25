<?php

namespace App\Assistant;

use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Beta\Messages\BetaToolUseBlock;
use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;

/**
 * The booking assistant on Claude (Faz 10), through the official SDK's Messages API. One request per
 * turn: system prompt cached (stable part first), strict tools, low effort (a chat), server-side
 * fallbacks on a refusal. This turn's reply goes back as it came (thinking blocks included); earlier
 * turns are plain text.
 */
final class ClaudeAssistantModel implements AssistantModel
{
    public function __construct(private readonly Client $client) {}

    public function turn(array $system, array $tools, array $transcript): AssistantTurn
    {
        try {
            $message = $this->client->beta->messages->create(
                maxTokens: (int) config('assistant.max_tokens'),
                messages: self::messages($transcript),
                model: (string) config('assistant.model'),
                fallbacks: 'default',
                outputConfig: ['effort' => (string) config('assistant.effort')],
                // Cache breakpoint after the stable part; the clock comes after it, so it does not break the cache.
                system: array_map(fn (string $text, int $i) => $i === 0
                    ? ['type' => 'text', 'text' => $text, 'cacheControl' => ['type' => 'ephemeral']]
                    : ['type' => 'text', 'text' => $text], $system, array_keys($system)),
                tools: array_map(fn (array $tool) => [
                    'name' => $tool['name'], 'description' => $tool['description'], 'inputSchema' => $tool['schema'], 'strict' => true,
                ], $tools),
                betas: ['server-side-fallback-2026-07-01'],
            );
        } catch (AnthropicException $e) {
            throw new AssistantError($e->getMessage(), 0, $e);
        }

        $text = '';
        $calls = [];
        foreach ($message->content as $block) {
            if ($block instanceof BetaTextBlock) {
                $text .= $block->text;
            } elseif ($block instanceof BetaToolUseBlock) {
                $calls[] = ['id' => $block->id, 'name' => $block->name, 'input' => $block->input];
            }
        }

        return new AssistantTurn((string) ($message->stopReason ?? 'end_turn'), $text, $calls, $message->content);
    }

    /** @return list<array{role: string, content: mixed}> */
    private static function messages(array $transcript): array
    {
        return array_map(fn (array $entry) => match ($entry['role']) {
            'customer' => ['role' => 'user', 'content' => $entry['text']],
            'assistant' => ['role' => 'assistant', 'content' => $entry['text']],
            'model' => ['role' => 'assistant', 'content' => $entry['raw']],
            'tool_results' => ['role' => 'user', 'content' => array_map(fn (array $r) => [
                'type' => 'tool_result', 'toolUseID' => $r['id'], 'content' => $r['content'], 'isError' => $r['isError'],
            ], $entry['results'])],
        }, $transcript);
    }
}
