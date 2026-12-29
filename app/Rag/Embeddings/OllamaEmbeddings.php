<?php

namespace App\Rag\Embeddings;

use App\Rag\Contracts\EmbeddingClient;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Free, local embeddings. Install Ollama, then: ollama pull nomic-embed-text
 * POST {OLLAMA_URL}/api/embed  {"model": "...", "input": ["..."]}  ->  {"embeddings": [[...]]}
 * nomic-embed-text returns 768 numbers, so set RAG_EMBEDDING_DIMENSIONS=768 before migrating.
 */
class OllamaEmbeddings implements EmbeddingClient
{
    public function __construct(
        private readonly string $url,
        private readonly string $modelName,
    ) {}

    public function embed(array $texts): array
    {
        $response = Http::timeout(120)->post(rtrim($this->url, '/').'/api/embed', [
            'model' => $this->modelName,
            'input' => array_values($texts),
        ]);

        if ($response->failed()) {
            throw new RuntimeException('Ollama embeddings failed ('.$response->status().'): '.$response->body());
        }

        return array_map(
            fn (array $vector) => array_map('floatval', $vector),
            $response->json('embeddings', []),
        );
    }

    public function model(): string
    {
        return 'ollama:'.$this->modelName;
    }

    public function tokensUsed(): int
    {
        return 0;
    }
}
