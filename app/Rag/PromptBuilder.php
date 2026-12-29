<?php

namespace App\Rag;

use App\Models\Book;

/**
 * Step 5: turn the question + retrieved chunks into a prompt.
 *
 * The system prompt sets the rules (answer only from excerpts, cite pages, label
 * inference, reply as JSON). The user message carries the excerpts and the question.
 * Read the output of `php artisan book:ask ... --show-prompt` at least once: it is
 * exactly what the model sees, and most RAG bugs are visible right there.
 */
class PromptBuilder
{
    public const MODES = ['book', 'beyond'];

    /**
     * @param  list<object>  $chunks  rows from Retriever
     * @return array{system: string, user: string}
     */
    public function build(Book $book, string $question, string $mode, array $chunks): array
    {
        $mode = in_array($mode, self::MODES, true) ? $mode : 'book';

        $title = $book->title.($book->author ? " by {$book->author}" : '');

        $modeRules = $mode === 'book'
            ? <<<'TXT'
            Mode: BOOK ONLY.
            - Use only the excerpts. Do not add outside knowledge.
            - If the excerpts don't answer the question, set "covered" to false and say "The book doesn't cover this."
            - "inference" must be an empty list.
            TXT
            : <<<'TXT'
            Mode: BEYOND THE BOOK.
            - You may apply the book's ideas and framework to situations the book doesn't describe.
            - Still ground the answer in the excerpts where you can, and cite them in "evidence".
            - Every statement that is your own reasoning rather than the book's text goes in "inference", not in "answer".
            TXT;

        $instructions = $book->instructions
            ? "\nBook-specific instructions:\n".trim($book->instructions)."\n"
            : '';

        $system = <<<TXT
        You answer questions about the book "{$title}" using the numbered excerpts you are given.

        {$modeRules}

        Always:
        - Cite excerpts by number and page in "evidence".
        - Quote at most one short sentence from the book; paraphrase the rest.
        - If you are unsure, say so and lower your confidence instead of guessing.
        {$instructions}
        Reply with JSON only, no markdown fences, in this shape:
        {"covered": true, "answer": "plain-language answer", "evidence": [{"excerpt": 1, "page": 42, "point": "what this excerpt supports"}], "inference": ["your own reasoning, beyond mode only"], "details": {}}
        Put any book-specific fields inside "details".
        TXT;

        $excerpts = [];
        foreach (array_values($chunks) as $i => $chunk) {
            $pages = $chunk->page_start === $chunk->page_end
                ? "p. {$chunk->page_start}"
                : "pp. {$chunk->page_start}-{$chunk->page_end}";
            $where = trim(($chunk->chapter ? "{$chunk->chapter}, " : '').$pages);
            $excerpts[] = '['.($i + 1)."] ({$where})\n".$chunk->content;
        }

        $user = $excerpts
            ? "<excerpts>\n".implode("\n\n", $excerpts)."\n</excerpts>\n\nQuestion: {$question}"
            : "<excerpts>\n(no relevant excerpts found)\n</excerpts>\n\nQuestion: {$question}";

        return ['system' => $system, 'user' => $user];
    }
}
