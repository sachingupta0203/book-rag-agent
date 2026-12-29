<?php

namespace App\Jobs;

use App\Models\Book;
use App\Rag\Ingestor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Ingesting can take a while (many embedding API calls), so the web upload hands it
 * to the queue and returns at once. Run a worker with: php artisan queue:work
 */
class IngestBookJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 1; // a failed embedding run usually needs a fix, not a blind retry

    public function __construct(public readonly int $bookId) {}

    public function handle(Ingestor $ingestor): void
    {
        $book = Book::find($this->bookId);

        if (! $book || ! $book->file_path) {
            return;
        }

        $ingestor->ingestInto($book, Storage::disk('local')->path($book->file_path));
    }

    public function failed(?Throwable $e): void
    {
        Book::whereKey($this->bookId)->update([
            'status' => Book::FAILED,
            'error' => $e?->getMessage() ?? 'The job failed.',
        ]);
    }
}
