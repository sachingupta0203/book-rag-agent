<?php

namespace App\Console\Commands;

use App\Models\Book;
use App\Rag\Chunker;
use App\Rag\Cost;
use App\Rag\Ingestor;
use App\Rag\TextExtractor;
use Illuminate\Console\Command;

class IngestBook extends Command
{
    protected $signature = 'book:ingest
        {path : PDF, .txt or .md file (keep it in the git-ignored books/ folder)}
        {--title= : Book title (defaults to the file name)}
        {--author=}
        {--instructions= : File with book-specific prompt instructions, e.g. prompts/personality-colours.md}
        {--fresh : Delete an existing book with the same title first}
        {--dry-run : Only extract and chunk; print stats and the first chunks, no API calls}';

    protected $description = 'Extract, chunk, embed and store a book in pgvector';

    public function handle(TextExtractor $extractor, Chunker $chunker): int
    {
        $path = $this->argument('path');
        $title = $this->option('title') ?: pathinfo($path, PATHINFO_FILENAME);

        if ($this->option('dry-run')) {
            $chunks = $chunker->chunk($extractor->pages($path));
            $tokens = array_sum(array_column($chunks, 'token_count'));
            $this->info(count($chunks)." chunks, about {$tokens} tokens.");
            $this->line('Embedding it with OpenAI would cost about ₹'.Cost::embeddingInr($tokens).'.');
            foreach (array_slice($chunks, 0, 3) as $i => $chunk) {
                $this->newLine();
                $this->comment("#{$i} {$chunk['chapter']} pp. {$chunk['page_start']}-{$chunk['page_end']} ({$chunk['token_count']} tokens)");
                $this->line(mb_substr($chunk['content'], 0, 400).'...');
            }

            return self::SUCCESS;
        }

        $instructions = null;
        if ($file = $this->option('instructions')) {
            $instructions = file_get_contents($file) ?: null;
        }

        if ($this->option('fresh')) {
            $deleted = Book::where('title', $title)->delete();
            if ($deleted) {
                $this->warn("Deleted {$deleted} existing book(s) titled \"{$title}\".");
            }
        }

        $bar = null;
        $book = app(Ingestor::class)->ingest(
            $path, $title, $this->option('author'), $instructions,
            function (int $done, int $total) use (&$bar) {
                $bar ??= $this->output->createProgressBar($total);
                $bar->setProgress($done);
            },
        );
        $bar?->finish();
        $this->newLine(2);

        $this->info("Stored \"{$book->title}\" as book #{$book->id}: {$book->chunks()->count()} chunks.");
        $this->line("Embedding model: {$book->embedding_model}, tokens billed: {$book->embedding_tokens} (≈ ₹".Cost::embeddingInr($book->embedding_tokens).').');
        $this->line("Next: php artisan book:search {$book->id} \"a question\"");

        return self::SUCCESS;
    }
}
