<?php

namespace App\Http\Controllers;

use App\Models\Book;
use Illuminate\Http\Request;
use Illuminate\View\View;

class QuestionController extends Controller
{
    public function index(Request $request, Book $book): View
    {
        $questions = $book->questions()
            ->when($request->filled('source'), fn ($q) => $q->where('source', $request->string('source')))
            ->when($request->filled('rating'), fn ($q) => $q->where('rating', (int) $request->input('rating')))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('books.questions', ['book' => $book, 'questions' => $questions]);
    }
}
