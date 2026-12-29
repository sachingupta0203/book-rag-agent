<?php

namespace App\Rag;

/**
 * Step 2: split pages into overlapping chunks of roughly `targetTokens` tokens.
 *
 * Why chunks? Embeddings work best on a focused passage, and you only want to pay
 * to send the model the few passages that matter, not the whole book.
 *
 * Rules:
 * - paragraphs are kept whole where possible (a split mid-thought hurts search)
 * - chunks never cross a chapter boundary
 * - each chunk repeats the last ~`overlapTokens` of the previous one, so an idea that
 *   sits on a boundary is still found whole in at least one chunk
 */
class Chunker
{
    public function __construct(
        private readonly int $targetTokens = 600,
        private readonly int $overlapTokens = 100,
        private readonly int $charsPerToken = 4,
        private readonly string $chapterPattern = '/^\s*(chapter|part)\s+([0-9]+|[ivxlc]+|[a-z]+)\b.*$/i',
    ) {}

    /**
     * @param  array<int, string>  $pages  page number => text
     * @return list<array{chapter: ?string, page_start: int, page_end: int, content: string, token_count: int}>
     */
    public function chunk(array $pages): array
    {
        $chunks = [];
        $buffer = [];          // list of ['text' => string, 'page' => int, 'carried' => bool]
        $chapter = null;

        foreach ($pages as $page => $text) {
            foreach ($this->paragraphs($text) as $paragraph) {
                if (preg_match($this->chapterPattern, $paragraph) && mb_strlen($paragraph) < 120) {
                    $this->flush($chunks, $buffer, $chapter, keepOverlap: false);
                    $chapter = $paragraph;
                }

                foreach ($this->splitLong($paragraph) as $piece) {
                    if ($buffer && $this->tokens($buffer) + $this->estimate($piece) > $this->targetTokens) {
                        $this->flush($chunks, $buffer, $chapter, keepOverlap: true);
                    }
                    $buffer[] = ['text' => $piece, 'page' => (int) $page, 'carried' => false];
                }
            }
        }

        $this->flush($chunks, $buffer, $chapter, keepOverlap: false);

        return $chunks;
    }

    public function estimate(string $text): int
    {
        return (int) ceil(mb_strlen($text) / $this->charsPerToken);
    }

    /** @return list<string> */
    private function paragraphs(string $text): array
    {
        $text = str_replace("\r\n", "\n", $text);
        $text = preg_replace('/(\w)-\n(\w)/u', '$1$2', $text);    // join words hyphenated across lines

        $paragraphs = [];
        foreach (preg_split('/\n\s*\n/', $text) as $block) {
            $block = trim(preg_replace('/\s+/u', ' ', $block));  // single newlines -> spaces
            if ($block !== '' && ! preg_match('/^\d{1,4}$/', $block)) { // drop bare page numbers
                $paragraphs[] = $block;
            }
        }

        return $paragraphs;
    }

    /** A paragraph longer than a whole chunk is split on sentence boundaries. */
    private function splitLong(string $paragraph): array
    {
        if ($this->estimate($paragraph) <= $this->targetTokens) {
            return [$paragraph];
        }

        $pieces = [];
        $current = '';
        foreach (preg_split('/(?<=[.!?])\s+/u', $paragraph) as $sentence) {
            if ($current !== '' && $this->estimate($current.' '.$sentence) > $this->targetTokens) {
                $pieces[] = $current;
                $current = '';
            }
            $current = trim($current.' '.$sentence);
        }
        if ($current !== '') {
            $pieces[] = $current;
        }

        return $pieces;
    }

    private function tokens(array $buffer): int
    {
        return array_sum(array_map(fn ($p) => $this->estimate($p['text']), $buffer));
    }

    private function flush(array &$chunks, array &$buffer, ?string $chapter, bool $keepOverlap): void
    {
        if (! $buffer) {
            return;
        }

        $content = implode("\n\n", array_column($buffer, 'text'));

        // Don't emit a chunk that is only the overlap carried over from the previous one.
        $onlyCarried = ! in_array(false, array_column($buffer, 'carried'), true);
        if (! $onlyCarried) {
            $chunks[] = [
                'chapter' => $chapter,
                'page_start' => $buffer[0]['page'],
                'page_end' => $buffer[count($buffer) - 1]['page'],
                'content' => $content,
                'token_count' => $this->estimate($content),
            ];
        }

        if (! $keepOverlap) {
            $buffer = [];

            return;
        }

        // Keep trailing paragraphs that fit in the overlap budget.
        $overlap = [];
        $tokens = 0;
        for ($i = count($buffer) - 1; $i >= 0; $i--) {
            $tokens += $this->estimate($buffer[$i]['text']);
            if ($tokens > $this->overlapTokens) {
                break;
            }
            array_unshift($overlap, ['carried' => true] + $buffer[$i]);
        }
        $buffer = $overlap;
    }
}
