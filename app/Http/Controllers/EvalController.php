<?php

namespace App\Http\Controllers;

use App\Jobs\RunEvalJob;
use App\Models\Book;
use App\Models\EvalRun;
use App\Rag\Evaluator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;

class EvalController extends Controller
{
    public function index(Book $book): View
    {
        $runs = $book->evalRuns()->latest()->get();
        $last = $runs->first();

        return view('evals.index', [
            'book' => $book,
            'runs' => $runs,
            'json' => old('questions', $last
                ? json_encode($last->questions, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : File::get(base_path('eval/questions.example.json'))),
            'autoRefresh' => $runs->contains(fn (EvalRun $r) => $r->isBusy()) ? 3 : null,
        ]);
    }

    public function store(Request $request, Book $book): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'questions' => ['required', 'string', 'max:200000'],
        ]);

        if (! $book->isReady()) {
            return back()->withInput()->with('error', 'The book must finish ingesting before you can run an eval.');
        }

        $questions = json_decode($data['questions'], true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return back()->withInput()->with('error', 'That is not valid JSON: '.json_last_error_msg());
        }

        if ($errors = Evaluator::validate($questions)) {
            return back()->withInput()->withErrors($errors);
        }

        $run = $book->evalRuns()->create([
            'name' => $data['name'] ?: 'Run '.now()->format('M j, H:i'),
            'status' => 'queued',
            'questions' => $questions,
            'total' => count($questions),
            'settings' => Evaluator::settings($book),
        ]);

        RunEvalJob::dispatch($run->id);

        return redirect()->route('evals.show', $run)->with('ok', 'Eval queued: '.count($questions).' questions.');
    }

    public function show(EvalRun $run): View
    {
        return view('evals.show', [
            'run' => $run,
            'book' => $run->book,
            'autoRefresh' => $run->isBusy() ? 3 : null,
        ]);
    }
}
