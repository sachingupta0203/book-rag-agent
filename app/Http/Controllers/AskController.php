<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Question;
use App\Rag\BookAgent;
use App\Rag\PromptBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class AskController extends Controller
{
    public function index(): View
    {
        return view('chat', ['books' => Book::orderBy('title')->get(['id', 'title', 'author'])]);
    }

    public function ask(Request $request, Book $book, BookAgent $agent): JsonResponse
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'max:2000'],
            'mode' => ['required', Rule::in(PromptBuilder::MODES)],
        ]);

        try {
            $result = $agent->ask($book, $data['question'], $data['mode']);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => $e->getMessage()], 502);
        }

        unset($result['prompt']); // keep the prompt server-side; use book:ask --show-prompt to see it

        return response()->json($result);
    }

    public function rate(Request $request, Question $question): JsonResponse
    {
        $data = $request->validate(['rating' => ['required', Rule::in([-1, 1])]]);
        $question->update(['rating' => $data['rating']]);

        return response()->json(['ok' => true]);
    }
}
