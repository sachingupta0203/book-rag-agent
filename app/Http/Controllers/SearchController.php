<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Rag\Retriever;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/** Retrieval only (no LLM): see which chunks a question would pull, and how close they are. */
class SearchController extends Controller
{
    public function show(Request $request, Book $book, Retriever $retriever): View
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:2000'],
            'k' => ['nullable', 'integer', 'min:1', 'max:30'],
        ]);

        $k = (int) ($data['k'] ?? config('rag.retrieval.top_k'));
        $rows = [];
        $error = null;

        if (filled($data['q'] ?? null) && $book->isReady()) {
            try {
                $rows = $retriever->retrieve($book, $data['q'], $k, withPinned: false);
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        return view('books.search', ['book' => $book, 'q' => $data['q'] ?? '', 'k' => $k, 'rows' => $rows, 'error' => $error]);
    }
}
