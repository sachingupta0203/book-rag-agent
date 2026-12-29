<?php

namespace Tests\Feature;

use App\Rag\Chat\AnthropicChat;
use App\Rag\Embeddings\OllamaEmbeddings;
use App\Rag\Embeddings\OpenAiEmbeddings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/**
 * Checks the exact HTTP requests sent to each provider, with Http::fake(),
 * so you can see the API shapes without spending anything.
 */
class ProviderClientsTest extends TestCase
{
    public function test_anthropic_request_and_response(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response([
            'model' => 'claude-haiku-5-5',
            'content' => [['type' => 'text', 'text' => '{"answer": "hi"}']],
            'stop_reason' => 'end_turn',
            'usage' => ['input_tokens' => 120, 'output_tokens' => 30],
        ])]);

        $chat = new AnthropicChat('sk-test', 'claude-haiku-5-5', 'claude-sonnet-5-6', 'https://api.anthropic.com/v1/messages', '2023-06-01', 512);
        $result = $chat->complete('system rules', 'question', 'claude-sonnet-5-6');

        $this->assertSame('{"answer": "hi"}', $result->text);
        $this->assertSame([120, 30], [$result->inputTokens, $result->outputTokens]);

        Http::assertSent(fn (Request $r) => $r->hasHeader('x-api-key', 'sk-test')
            && $r->hasHeader('anthropic-version', '2023-06-01')
            && $r['model'] === 'claude-sonnet-5-6'
            && $r['system'] === 'system rules'
            && $r['max_tokens'] === 512
            && $r['messages'] === [['role' => 'user', 'content' => 'question']]);
    }

    public function test_anthropic_without_key_explains_what_to_do(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('ANTHROPIC_API_KEY');

        (new AnthropicChat(null, 'm', 'm', 'https://api.anthropic.com/v1/messages', '2023-06-01', 512))->complete('s', 'u');
    }

    public function test_openai_embeddings_keep_input_order(): void
    {
        Http::fake(['api.openai.com/*' => Http::response([
            'data' => [
                ['index' => 1, 'embedding' => [0.0, 1.0]],
                ['index' => 0, 'embedding' => [1.0, 0.0]],
            ],
            'usage' => ['total_tokens' => 7],
        ])]);

        $client = new OpenAiEmbeddings('sk-test', 'text-embedding-3-small', 'https://api.openai.com/v1/embeddings');
        $vectors = $client->embed(['first', 'second']);

        $this->assertSame([[1.0, 0.0], [0.0, 1.0]], $vectors);
        $this->assertSame(7, $client->tokensUsed());
        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer sk-test') && $r['input'] === ['first', 'second']);
    }

    public function test_ollama_embeddings(): void
    {
        Http::fake(['localhost:11434/*' => Http::response(['embeddings' => [[0.5, 0.5]]])]);

        $vectors = (new OllamaEmbeddings('http://localhost:11434', 'nomic-embed-text'))->embed(['hello']);

        $this->assertSame([[0.5, 0.5]], $vectors);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/embed') && $r['model'] === 'nomic-embed-text');
    }
}
