<?php

namespace Tests\Unit;

use App\Rag\Chunker;
use PHPUnit\Framework\TestCase;

class ChunkerTest extends TestCase
{
    private function pages(): array
    {
        $text = file_get_contents(__DIR__.'/../Fixtures/sample-handbook.txt');
        $pages = [];
        foreach (explode("\f", $text) as $i => $page) {
            $pages[$i + 1] = $page;
        }

        return $pages;
    }

    public function test_chunks_never_cross_chapters(): void
    {
        $chunks = (new Chunker(targetTokens: 1000, overlapTokens: 0))->chunk($this->pages());

        $this->assertCount(2, $chunks);
        $this->assertStringStartsWith('Chapter 1', $chunks[0]['chapter']);
        $this->assertSame([1, 2], [$chunks[0]['page_start'], $chunks[0]['page_end']]);
        $this->assertStringStartsWith('Chapter 2', $chunks[1]['chapter']);
        $this->assertSame([3, 4], [$chunks[1]['page_start'], $chunks[1]['page_end']]);
        $this->assertStringNotContainsString('Aphids', $chunks[0]['content']);
    }

    public function test_small_chunks_overlap(): void
    {
        $chunks = (new Chunker(targetTokens: 80, overlapTokens: 50))->chunk($this->pages());

        $this->assertGreaterThan(2, count($chunks));

        // The last paragraph of a chunk reappears in the next one in the same chapter.
        $first = explode("\n\n", $chunks[0]['content']);
        $this->assertSame($chunks[0]['chapter'], $chunks[1]['chapter']);
        $this->assertStringContainsString(end($first), $chunks[1]['content']);
        $this->assertStringStartsNotWith($chunks[1]['content'], $chunks[0]['content']);
    }

    public function test_bare_page_numbers_are_dropped(): void
    {
        $chunks = (new Chunker(targetTokens: 1000, overlapTokens: 0))->chunk($this->pages());

        $this->assertDoesNotMatchRegularExpression('/\n\n12(\n|$)/', $chunks[0]['content']);
    }

    public function test_long_paragraph_is_split_on_sentences(): void
    {
        $long = implode(' ', array_fill(0, 60, 'This sentence is about soil and water.'));
        $chunks = (new Chunker(targetTokens: 100, overlapTokens: 0))->chunk([1 => $long]);

        $this->assertGreaterThan(1, count($chunks));
        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(100, $chunk['token_count']);
            $this->assertStringEndsWith('.', $chunk['content']);
        }
    }
}
