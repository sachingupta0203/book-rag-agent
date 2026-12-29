<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Question;
use App\Rag\Cost;
use Illuminate\View\View;

class CostController extends Controller
{
    public function __invoke(): View
    {
        $byModel = Question::query()
            ->join('books', 'books.id', '=', 'questions.book_id')
            ->selectRaw('books.title, questions.model, questions.source, count(*) as n, sum(input_tokens) as input, sum(output_tokens) as output, sum(cost_inr) as cost, avg(latency_ms) as latency')
            ->groupBy('books.title', 'questions.model', 'questions.source')
            ->orderBy('books.title')
            ->get();

        $books = Book::orderBy('title')->get(['id', 'title', 'embedding_model', 'embedding_tokens']);
        $embeddingCost = $books->sum(fn (Book $b) => Cost::embeddingInr((int) $b->embedding_tokens));

        $questions = (int) $byModel->sum('n');
        $chatCost = (float) $byModel->sum('cost');

        return view('costs', [
            'byModel' => $byModel,
            'books' => $books,
            'chatCost' => $chatCost,
            'embeddingCost' => $embeddingCost,
            'questions' => $questions,
            'perQuestion' => $questions ? $chatCost / $questions : 0,
            'pricing' => config('rag.pricing'),
        ]);
    }
}
