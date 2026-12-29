<?php

namespace App\Rag\Embeddings;

use App\Rag\Contracts\EmbeddingClient;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * POST https://api.openai.com/v1/embeddings
 * Request:  {"model": "...", "input": ["text 1", "text 2"]}
 * Response: {"data": [{"index": 0, "embedding": [...]}, ...], "usage": {"total_tokens": 123}}
 */
class OpenAiEmbeddings implements EmbeddingClient
{
    private int $tokens = 0;

    public function __construct(
        private readonly ?string $key,
        private readonly string $modelName,
        private readonly string $url,
    ) {}

    public function embed(array $texts): array
    {
        if (! $this->key) {
            throw new RuntimeException('OPENAI_API_KEY is not set. Add it to .env, or set RAG_EMBEDDINGS_DRIVER=ollama or fake.');
        }

        $response = Http::withToken($this->key)
            ->timeout(60)
            ->retry(3, 2000, throw: false) // retries 429/5xx a few times: rate limits are normal
            ->post($this->url, ['model' => $this->modelName, 'input' => array_values($texts)]);

        if ($response->failed()) {
            throw new RuntimeException('OpenAI embeddings failed ('.$response->status().'): '.$response->body());
        }

        $this->tokens += (int) $response->json('usage.total_tokens', 0);

        // Sort by index: the API returns one item per input, and order is what ties a vector to its text.
        return collect($response->json('data'))
            ->sortBy('index')
            ->map(fn (array $row) => array_map('floatval', $row['embedding']))
            ->values()
            ->all();
    }

    public function model(): string
    {
        return $this->modelName;
    }

    public function tokensUsed(): int
    {
        return $this->tokens;
    }
}
