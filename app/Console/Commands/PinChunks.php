<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class PinChunks extends Command
{
    use ResolvesBook;

    protected $signature = 'book:pin {book} {chunks* : Chunk IDs from book:chunks} {--unpin}';

    protected $description = 'Pin chunks so they are sent with every question (e.g. the book\'s framework summary)';

    public function handle(): int
    {
        $book = $this->book($this->argument('book'));
        $count = $book->chunks()->whereIn('id', $this->argument('chunks'))->update(['is_pinned' => ! $this->option('unpin')]);

        $this->info(($this->option('unpin') ? 'Unpinned' : 'Pinned')." {$count} chunk(s).");
        $this->line('Each pinned chunk adds about 600 input tokens to every question, so keep it to 1-3.');

        return self::SUCCESS;
    }
}
