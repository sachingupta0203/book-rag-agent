<?php

namespace Tests\Unit;

use App\Rag\Embeddings\FakeEmbeddings;
use PHPUnit\Framework\TestCase;

class FakeEmbeddingsTest extends TestCase
{
    private function cosine(array $a, array $b): float
    {
        return array_sum(array_map(fn ($x, $y) => $x * $y, $a, $b));
    }

    public function test_vectors_are_normalised_and_shared_words_are_closer(): void
    {
        [$water, $watering, $birds] = (new FakeEmbeddings(256))->embed([
            'how often should I water tomatoes',
            'water tomatoes deeply twice a week',
            'birds eat caterpillars and berries',
        ]);

        $this->assertEqualsWithDelta(1.0, $this->cosine($water, $water), 1e-9);
        $this->assertGreaterThan($this->cosine($water, $birds), $this->cosine($water, $watering));
    }
}
