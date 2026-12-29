<?php

namespace App\Rag;

use App\Models\Book;
use App\Rag\Contracts\EmbeddingClient;
use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Steps 1-3 together: extract -> chunk -> embed -> store in pgvector.
 * Runs once per book (or again after you change chunk size or embedding model).
 *
 * The CLI calls ingest() directly; the web upload creates the Book first and runs
 * ingestInto() inside a queued job (IngestBookJob), so the page can show progress.
 */
class Ingestor
{
    public function __construct(
        private readonly TextExtractor $extractor,
        private readonly Chunker $chunker,
        private readonly EmbeddingClient $embeddings,
    ) {}

    /**
     * @param  Closure(int $done, int $total): void|null  $progress
     */
    public function ingest(string $path, string $title, ?string $author = null, ?string $instructions = null, ?Closure $progress = null): Book
    {
        $book = Book::create([
            'title' => $title,
            'author' => $author,
            'status' => Book::PROCESSING,
            'source_file' => basename($path),
            'instructions' => $instructions,
            'embedding_model' => $this->embeddings->model(),
            'chunk_tokens' => (int) config('rag.chunking.target_tokens'),
            'chunk_overlap' => (int) config('rag.chunking.overlap_tokens'),
        ]);

        $this->ingestInto($book, $path, $progress);

        return $book->fresh();
    }

    /**
     * (Re)builds all chunks of an existing book. On failure the book is marked failed
     * with the error message, and its old chunks are left untouched.
     */
    public function ingestInto(Book $book, string $path, ?Closure $progress = null): void
    {
        try {
            $book->update(['status' => Book::PROCESSING, 'error' => null, 'chunks_done' => 0, 'chunks_total' => 0]);

            $pages = $this->extractor->pages($path);
            $chunks = $this->chunker->chunk($pages);

            if (! $chunks) {
                throw new RuntimeException('No chunks produced. Check the extracted text.');
            }

            $book->update(['chunks_total' => count($chunks)]);

            $vectors = $this->embedAll($chunks, function (int $done, int $total) use ($book, $progress) {
                $book->update(['chunks_done' => $done]);
                $progress?->__invoke($done, $total);
            });

            DB::transaction(function () use ($book, $chunks, $vectors) {
                // Re-ingesting replaces the old chunks (and forgets their pins).
                $book->chunks()->delete();

                $now = now();
                foreach ($chunks as $i => $chunk) {
                    DB::insert(
                        'INSERT INTO chunks (book_id, chapter, page_start, page_end, chunk_index, content, token_count, is_pinned, embedding, created_at, updated_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, false, ?::vector, ?, ?)',
                        [
                            $book->id, $chunk['chapter'] ? mb_substr($chunk['chapter'], 0, 255) : null,
                            $chunk['page_start'], $chunk['page_end'], $i,
                            $chunk['content'], $chunk['token_count'],
                            Vector::literal($vectors[$i]), $now, $now,
                        ],
                    );
                }

                $book->update([
                    'status' => Book::READY,
                    'embedding_model' => $this->embeddings->model(),
                    'chunk_tokens' => (int) config('rag.chunking.target_tokens'),
                    'chunk_overlap' => (int) config('rag.chunking.overlap_tokens'),
                    'embedding_tokens' => $this->embeddings->tokensUsed(),
                ]);
            });
        } catch (Throwable $e) {
            $book->update(['status' => Book::FAILED, 'error' => $e->getMessage()]);

            throw $e;
        }
    }

    /**
     * Embed first, store second: if the API fails halfway, nothing half-written is left behind.
     *
     * @return list<list<float>>
     */
    private function embedAll(array $chunks, Closure $progress): array
    {
        $dimensions = (int) config('rag.embeddings.dimensions');
        $batchSize = max(1, (int) config('rag.embeddings.batch_size'));

        $vectors = [];
        foreach (array_chunk($chunks, $batchSize) as $batch) {
            $batchVectors = $this->embeddings->embed(array_column($batch, 'content'));

            if (count($batchVectors) !== count($batch)) {
                throw new RuntimeException('Embedding API returned '.count($batchVectors).' vectors for '.count($batch).' texts.');
            }

            foreach ($batchVectors as $vector) {
                if (count($vector) !== $dimensions) {
                    throw new RuntimeException(sprintf(
                        'Model %s returned %d dimensions but the chunks table expects %d. Set RAG_EMBEDDING_DIMENSIONS=%d and run php artisan migrate:fresh.',
                        $this->embeddings->model(), count($vector), $dimensions, count($vector),
                    ));
                }
                $vectors[] = $vector;
            }

            $progress(count($vectors), count($chunks));
        }

        return $vectors;
    }
}
