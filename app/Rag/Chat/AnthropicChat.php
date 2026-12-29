<?php

namespace App\Rag\Chat;

use App\Rag\Contracts\ChatClient;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Claude Messages API, called with plain HTTP so you can see the whole request.
 *
 * POST https://api.anthropic.com/v1/messages
 * Headers: x-api-key, anthropic-version, content-type: application/json
 * Body:    {"model", "max_tokens", "system", "messages": [{"role": "user", "content": "..."}]}
 * Reply:   {"content": [{"type": "text", "text": "..."}], "usage": {"input_tokens", "output_tokens"}}
 */
class AnthropicChat implements ChatClient
{
    public function __construct(
        private readonly ?string $key,
        private readonly string $model,
        private readonly string $beyondModel,
        private readonly string $url,
        private readonly string $version,
        private readonly int $maxTokens,
    ) {}

    public function complete(string $system, string $user, ?string $model = null): ChatResult
    {
        if (! $this->key) {
            throw new RuntimeException('ANTHROPIC_API_KEY is not set. Add it to .env, or set RAG_CHAT_DRIVER=ollama or fake.');
        }

        $model ??= $this->model;

        $response = Http::withHeaders([
            'x-api-key' => $this->key,
            'anthropic-version' => $this->version,
        ])
            ->timeout(120)
            ->retry(3, 2000, throw: false)
            ->post($this->url, [
                'model' => $model,
                'max_tokens' => $this->maxTokens,
                'system' => $system,
                'messages' => [
                    ['role' => 'user', 'content' => $user],
                ],
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Claude API failed ('.$response->status().'): '.$response->body());
        }

        $text = collect($response->json('content', []))
            ->where('type', 'text')
            ->pluck('text')
            ->implode("\n");

        if ($response->json('stop_reason') === 'max_tokens') {
            // The answer was cut off. Raise RAG_MAX_TOKENS or ask for shorter answers.
            $text .= "\n[truncated: hit max_tokens]";
        }

        return new ChatResult(
            text: $text,
            model: $response->json('model', $model),
            inputTokens: (int) $response->json('usage.input_tokens', 0),
            outputTokens: (int) $response->json('usage.output_tokens', 0),
        );
    }

    public function defaultModel(): string
    {
        return $this->model;
    }

    public function beyondModel(): string
    {
        return $this->beyondModel;
    }
}
