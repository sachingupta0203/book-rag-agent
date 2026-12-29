<?php

namespace App\Rag;

use App\Models\Book;
use App\Rag\Contracts\EmbeddingClient;
use Illuminate\Support\Facades\DB;

/**
 * Step 4: find the chunks closest in meaning to the question.
 *
 * `<=>` is pgvector's cosine distance: 0 = same direction (very similar), 1 = unrelated,
 * 2 = opposite. ORDER BY distance LIMIT k = "the k most similar chunks".
 */
class Retriever
{
    public function __construct(private readonly EmbeddingClient $embeddings) {}

    /**
     * @return list<object{id:int, chapter:?string, page_start:int, page_end:int, content:string, distance:?float, is_pinned:bool}>
     */
    public function retrieve(Book $book, string $query, ?int $k = null, bool $withPinned = true): array
    {
        $k ??= (int) config('rag.retrieval.top_k');
        $maxDistance = config('rag.retrieval.max_distance');

        $vector = Vector::literal($this->embeddings->embed([$query])[0]);

        $nearest = DB::select(
            'SELECT id, chapter, page_start, page_end, content, is_pinned, embedding <=> ?::vector AS distance
             FROM chunks
             WHERE book_id = ?
             ORDER BY embedding <=> ?::vector
             LIMIT ?',
            [$vector, $book->id, $vector, $k],
        );

        if ($maxDistance !== null) {
            $nearest = array_values(array_filter($nearest, fn ($row) => $row->distance <= $maxDistance));
        }

        if (! $withPinned) {
            return $nearest;
        }

        // Pinned chunks first (always included), then the search results without duplicates.
        $pinned = DB::select(
            'SELECT id, chapter, page_start, page_end, content, is_pinned, NULL::float AS distance
             FROM chunks WHERE book_id = ? AND is_pinned ORDER BY chunk_index',
            [$book->id],
        );

        $pinnedIds = array_column($pinned, 'id');

        return array_merge(
            $pinned,
            array_values(array_filter($nearest, fn ($row) => ! in_array($row->id, $pinnedIds, true))),
        );
    }
}
