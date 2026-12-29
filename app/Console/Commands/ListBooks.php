<?php

namespace App\Console\Commands;

use App\Models\Book;
use Illuminate\Console\Command;

class ListBooks extends Command
{
    protected $signature = 'book:list';

    protected $description = 'List ingested books';

    public function handle(): int
    {
        $this->table(
            ['ID', 'Title', 'Chunks', 'Pinned', 'Embedding model', 'Chunk tokens', 'Questions'],
            Book::withCount(['chunks', 'questions', 'chunks as pinned_count' => fn ($q) => $q->where('is_pinned', true)])
                ->get()
                ->map(fn (Book $b) => [$b->id, $b->title, $b->chunks_count, $b->pinned_count, $b->embedding_model, "{$b->chunk_tokens} / {$b->chunk_overlap}", $b->questions_count]),
        );

        return self::SUCCESS;
    }
}
