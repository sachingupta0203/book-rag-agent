<?php

namespace App\Providers;

use App\Rag\Chat\AnthropicChat;
use App\Rag\Chat\FakeChat;
use App\Rag\Chat\OllamaChat;
use App\Rag\Chunker;
use App\Rag\Contracts\ChatClient;
use App\Rag\Contracts\EmbeddingClient;
use App\Rag\Embeddings\FakeEmbeddings;
use App\Rag\Embeddings\OllamaEmbeddings;
use App\Rag\Embeddings\OpenAiEmbeddings;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * The rest of the code only knows the EmbeddingClient and ChatClient interfaces.
     * Swapping providers is a .env change, not a code change.
     */
    public function register(): void
    {
        $this->app->bind(EmbeddingClient::class, function () {
            $c = config('rag.embeddings');

            return match ($c['driver']) {
                'openai' => new OpenAiEmbeddings($c['openai']['key'], $c['openai']['model'], $c['openai']['url']),
                'ollama' => new OllamaEmbeddings($c['ollama']['url'], $c['ollama']['model']),
                'fake' => new FakeEmbeddings((int) $c['dimensions']),
                default => throw new InvalidArgumentException("Unknown RAG_EMBEDDINGS_DRIVER: {$c['driver']}"),
            };
        });

        $this->app->bind(ChatClient::class, function () {
            $c = config('rag.chat');

            return match ($c['driver']) {
                'anthropic' => new AnthropicChat(
                    $c['anthropic']['key'], $c['anthropic']['model'], $c['anthropic']['beyond_model'],
                    $c['anthropic']['url'], $c['anthropic']['version'], (int) $c['max_tokens'],
                ),
                'ollama' => new OllamaChat($c['ollama']['url'], $c['ollama']['model']),
                'fake' => new FakeChat,
                default => throw new InvalidArgumentException("Unknown RAG_CHAT_DRIVER: {$c['driver']}"),
            };
        });

        $this->app->bind(Chunker::class, fn () => new Chunker(
            (int) config('rag.chunking.target_tokens'),
            (int) config('rag.chunking.overlap_tokens'),
            (int) config('rag.chunking.chars_per_token'),
            (string) config('rag.chunking.chapter_pattern'),
        ));
    }

    public function boot(): void
    {
        //
    }
}
