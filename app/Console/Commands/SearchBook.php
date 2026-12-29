<?php

namespace App\Console\Commands;

use App\Rag\Retriever;
use Illuminate\Console\Command;

class SearchBook extends Command
{
    use ResolvesBook;

    protected $signature = 'book:search {book} {query} {--k=5}';

    protected $description = 'Retrieval only: show the nearest chunks and their distances (no LLM call)';

    public function handle(Retriever $retriever): int
    {
        $rows = $retriever->retrieve($this->book($this->argument('book')), $this->argument('query'), (int) $this->option('k'), withPinned: false);

        $this->table(
            ['Chunk', 'Distance', 'Pages', 'Chapter', 'Start of text'],
            array_map(fn ($r) => [
                $r->id,
                number_format((float) $r->distance, 4),
                "{$r->page_start}-{$r->page_end}",
                mb_substr((string) $r->chapter, 0, 25),
                mb_substr(preg_replace('/\s+/', ' ', $r->content), 0, 70),
            ], $rows),
        );
        $this->line('Lower distance = closer in meaning. Read the chunks: is the answer really in there?');

        return self::SUCCESS;
    }
}
