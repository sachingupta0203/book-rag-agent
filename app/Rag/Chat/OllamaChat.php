<?php

namespace App\Rag\Chat;

use App\Rag\Contracts\ChatClient;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Free local model through Ollama: ollama pull llama3.1:8b
 * Expect weaker reasoning and messier JSON than Claude; that contrast is itself worth learning.
 */
class OllamaChat implements ChatClient
{
    public function __construct(
        private readonly string $url,
        private readonly string $model,
    ) {}

    public function complete(string $system, string $user, ?string $model = null): ChatResult
    {
        $model ??= $this->model;

        $response = Http::timeout(300)->post(rtrim($this->url, '/').'/api/chat', [
            'model' => $model,
            'stream' => false,
            'format' => 'json',
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $user],
            ],
        ]);

        if ($response->failed()) {
            throw new RuntimeException('Ollama chat failed ('.$response->status().'): '.$response->body());
        }

        return new ChatResult(
            text: (string) $response->json('message.content', ''),
            model: 'ollama:'.$model,
            inputTokens: (int) $response->json('prompt_eval_count', 0),
            outputTokens: (int) $response->json('eval_count', 0),
        );
    }

    public function defaultModel(): string
    {
        return $this->model;
    }

    public function beyondModel(): string
    {
        return $this->model;
    }
}
