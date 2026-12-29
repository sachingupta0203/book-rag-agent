<?php

namespace App\Rag\Embeddings;

use App\Rag\Contracts\EmbeddingClient;
use Illuminate\Support\Str;

/**
 * Offline stand-in for a real embedding model, for tests and for trying the
 * pipeline before you buy API credit.
 *
 * Each word is hashed into one of N slots ("hashing trick"), then the vector is
 * normalised. Texts that share words end up close together, so search works for
 * exact words, but NOT for meaning: "angry" and "furious" look unrelated here.
 * Comparing this with a real model is a good lesson in what embeddings add.
 */
class FakeEmbeddings implements EmbeddingClient
{
    private const STOP_WORDS = ['the', 'a', 'an', 'and', 'or', 'of', 'to', 'in', 'is', 'are', 'it', 'for', 'on', 'with', 'what', 'how', 'does', 'do', 'this', 'that', 'be', 'as', 'by', 'at', 'from'];

    public function __construct(private readonly int $dimensions) {}

    public function embed(array $texts): array
    {
        return array_map(fn (string $text) => $this->vector($text), array_values($texts));
    }

    private function vector(string $text): array
    {
        $vector = array_fill(0, $this->dimensions, 0.0);

        foreach (preg_split('/[^a-z0-9]+/', Str::lower($text), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            if (strlen($word) < 3 || in_array($word, self::STOP_WORDS, true)) {
                continue;
            }
            $vector[crc32($word) % $this->dimensions] += 1.0;
        }

        $length = sqrt(array_sum(array_map(fn ($v) => $v * $v, $vector)));

        if ($length == 0.0) {
            $vector[0] = 1.0; // pgvector cannot compute cosine distance for an all-zero vector

            return $vector;
        }

        return array_map(fn ($v) => $v / $length, $vector);
    }

    public function model(): string
    {
        return 'fake-hash';
    }

    public function tokensUsed(): int
    {
        return 0;
    }
}
