<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class ShowChunks extends Command
{
    use ResolvesBook;

    protected $signature = 'book:chunks {book : ID or part of the title} {--find= : Only chunks containing this text} {--limit=20}';

    protected $description = 'Browse a book\'s chunks (find the ones worth pinning)';

    public function handle(): int
    {
        $query = $this->book($this->argument('book'))->chunks()->orderBy('chunk_index');

        if ($find = $this->option('find')) {
            $query->where('content', 'ilike', "%{$find}%");
        }

        foreach ($query->limit((int) $this->option('limit'))->get() as $chunk) {
            $pin = $chunk->is_pinned ? ' [pinned]' : '';
            $this->comment("#{$chunk->id} {$chunk->chapter} {$chunk->pagesLabel()}{$pin}");
            $this->line(mb_substr($chunk->content, 0, 300).'...');
            $this->newLine();
        }

        return self::SUCCESS;
    }
}
