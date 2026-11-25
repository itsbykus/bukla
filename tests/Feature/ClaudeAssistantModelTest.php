<?php

use Anthropic\Client;
use App\Assistant\AssistantError;
use App\Assistant\AssistantModel;
use App\Assistant\BookingTools;
use App\Assistant\ClaudeAssistantModel;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/** A PSR-18 transport for the official SDK: records requests, answers from a queue. */
final class FakeAnthropicTransport implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @param list<ResponseInterface> $responses */
    public function __construct(public array $responses) {}

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;

        return array_shift($this->responses) ?? new Response(500, [], '{}');
    }

    /** @return array<string, mixed> */
    public function body(int $i = 0): array
    {
        return json_decode((string) $this->requests[$i]->getBody(), true);
    }
}

function claudeReply(array $content, string $stop = 'end_turn'): Response
{
    return new Response(200, ['content-type' => 'application/json'], json_encode([
        'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5', 'content' => $content,
        'stop_reason' => $stop, 'stop_sequence' => null, 'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
    ]));
}

function claudeModel(FakeAnthropicTransport $transport): ClaudeAssistantModel
{
    return new ClaudeAssistantModel(new Client(apiKey: 'sk-ant-test', requestOptions: ['transporter' => $transport, 'maxRetries' => 0]));
}

it('sends the system prompt cached, strict tools, low effort and server-side fallbacks', function () {
    $transport = new FakeAnthropicTransport([claudeReply([['type' => 'text', 'text' => 'Merhaba!']])]);

    claudeModel($transport)->turn(['SYSTEM', 'Now: Monday'], BookingTools::definitions(), [['role' => 'customer', 'text' => 'Selam']]);

    $body = $transport->body();
    expect($body['model'])->toBe('claude-opus-5-5')
        ->and($body['max_tokens'])->toBe(4096)
        ->and($body['output_config'])->toBe(['effort' => 'low'])
        ->and($body['system'])->toBe([['type' => 'text', 'text' => 'SYSTEM', 'cache_control' => ['type' => 'ephemeral']], ['type' => 'text', 'text' => 'Now: Monday']]) // the clock after the cached part
        ->and($body['fallbacks'])->toBe('default')
        ->and($body)->not->toHaveKey('thinking')->not->toHaveKey('tool_choice')
        ->and($body['tools'][0])->toMatchArray(['name' => 'find_free_times', 'strict' => true])
        ->and($body['tools'][0]['input_schema']['additionalProperties'])->toBeFalse()
        ->and($body['messages'])->toBe([['role' => 'user', 'content' => 'Selam']])
        ->and($transport->requests[0]->getHeaderLine('anthropic-beta'))->toContain('server-side-fallback-2026-07-01');
});

it('reads text and tool calls from the response', function () {
    $transport = new FakeAnthropicTransport([claudeReply([
        ['type' => 'text', 'text' => 'Bakıyorum.'],
        ['type' => 'tool_use', 'id' => 'tu_1', 'name' => 'find_free_times', 'input' => ['service_id' => 3, 'date' => '2027-01-05', 'staff_id' => null]],
    ], 'tool_use')]);

    $turn = claudeModel($transport)->turn(['S'], BookingTools::definitions(), [['role' => 'customer', 'text' => 'Yarın?']]);

    expect($turn->stopReason)->toBe('tool_use')->and($turn->text)->toBe('Bakıyorum.')
        ->and($turn->toolCalls)->toBe([['id' => 'tu_1', 'name' => 'find_free_times', 'input' => ['service_id' => 3, 'date' => '2027-01-05', 'staff_id' => null]]]);
});

it('maps the transcript to Claude messages and sends the model reply back as it came', function () {
    $transport = new FakeAnthropicTransport([
        claudeReply([['type' => 'tool_use', 'id' => 'tu_1', 'name' => 'my_appointments', 'input' => (object) []]], 'tool_use'),
        claudeReply([['type' => 'text', 'text' => 'Randevun yok.']]),
    ]);
    $model = claudeModel($transport);
    $transcript = [['role' => 'customer', 'text' => 'Merhaba'], ['role' => 'assistant', 'text' => 'Selam!'], ['role' => 'customer', 'text' => 'Randevum var mı?']];

    $first = $model->turn(['S'], BookingTools::definitions(), $transcript);
    $transcript[] = ['role' => 'model', 'raw' => $first->raw];
    $transcript[] = ['role' => 'tool_results', 'results' => [['id' => 'tu_1', 'content' => '{"appointments":[]}', 'isError' => false]]];
    $model->turn(['S'], BookingTools::definitions(), $transcript);

    $messages = $transport->body(1)['messages'];
    expect(array_column($messages, 'role'))->toBe(['user', 'assistant', 'user', 'assistant', 'user'])
        ->and($messages[3]['content'][0])->toMatchArray(['type' => 'tool_use', 'id' => 'tu_1', 'name' => 'my_appointments'])
        ->and($messages[4]['content'])->toBe([['type' => 'tool_result', 'tool_use_id' => 'tu_1', 'content' => '{"appointments":[]}', 'is_error' => false]]);
});

it('turns API failures into an assistant error', function () {
    $transport = new FakeAnthropicTransport([new Response(529, ['content-type' => 'application/json'], json_encode(['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']]))]);

    expect(fn () => claudeModel($transport)->turn(['S'], [], [['role' => 'customer', 'text' => 'x']]))->toThrow(AssistantError::class);
});

it('binds the Claude driver when configured', function () {
    config(['assistant.driver' => 'claude', 'services.anthropic.key' => 'sk-ant-test']);
    app()->forgetInstance(AssistantModel::class);

    expect(app(AssistantModel::class))->toBeInstanceOf(ClaudeAssistantModel::class);
});
