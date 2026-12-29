<?php

namespace App\Console\Commands;

use App\Rag\Evaluator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Runs a fixed set of questions and scores them. The Evals page does the same in the browser.
 */
class EvalBook extends Command
{
    use ResolvesBook;

    protected $signature = 'book:eval {book} {file=eval/questions.example.json} {--only= : Run only questions whose id starts with this}';

    protected $description = 'Score the agent on a fixed question set';

    public function handle(Evaluator $evaluator): int
    {
        $book = $this->book($this->argument('book'));
        $questions = json_decode((string) @file_get_contents($this->argument('file')), true);

        if ($errors = Evaluator::validate($questions)) {
            throw new RuntimeException(implode(' ', $errors));
        }

        if ($only = $this->option('only')) {
            $questions = array_values(array_filter($questions, fn ($q) => str_starts_with($q['id'], $only)));
        }

        $summary = $evaluator->run($book, $questions);

        $this->table(['ID', 'Mode', 'Right pages retrieved', 'Result', 'Cost'], array_map(fn ($r) => [
            $r['id'],
            $r['mode'],
            $r['retrieval_hit'] === null ? '-' : ($r['retrieval_hit'] ? 'yes' : 'NO'),
            $r['passed'] ? 'pass' : 'FAIL: '.implode(', ', $r['failed_checks']),
            '₹'.$r['cost_inr'],
        ], $summary['results']));

        $this->info("{$summary['passed']}/{$summary['total']} passed · total ≈ ₹".round($summary['cost_inr'], 2));
        $this->line('Automatic checks only catch structure. Read the answers too: a "pass" can still be wrong.');

        $path = 'eval/book-'.$book->id.'-'.now()->format('Ymd-His').'.json';
        Storage::put($path, json_encode(['book' => $book->only(['id', 'title'])] + $summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->line("Saved to storage/app/private/{$path}");

        return self::SUCCESS;
    }
}
