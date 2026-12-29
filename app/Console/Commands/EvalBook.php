<?php

namespace App\Console\Commands;

use App\Rag\BookAgent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Runs a fixed set of questions and scores them, so you can change one setting
 * (chunk size, top_k, model, prompt) and see whether things got better or worse.
 */
class EvalBook extends Command
{
    use ResolvesBook;

    protected $signature = 'book:eval {book} {file=eval/questions.example.json} {--only= : Run only questions whose id starts with this}';

    protected $description = 'Score the agent on a fixed question set';

    public function handle(BookAgent $agent): int
    {
        $book = $this->book($this->argument('book'));
        $questions = json_decode((string) @file_get_contents($this->argument('file')), true);

        if (! is_array($questions)) {
            throw new RuntimeException('Could not read a JSON list of questions from '.$this->argument('file'));
        }

        if ($only = $this->option('only')) {
            $questions = array_filter($questions, fn ($q) => str_starts_with($q['id'], $only));
        }

        $rows = [];
        $results = [];
        $totalCost = 0.0;

        foreach ($questions as $q) {
            $mode = $q['mode'] ?? 'book';
            $r = $agent->ask($book, $q['question'], $mode, 'eval');
            $a = $r['answer'];
            $totalCost += $r['cost_inr'];

            $retrievalHit = null;
            if (! empty($q['expected_pages'])) {
                $retrievalHit = collect($r['retrieved'])->contains(fn ($c) => collect($q['expected_pages'])
                    ->contains(fn ($p) => $p >= $c['page_start'] && $p <= $c['page_end']));
            }

            $checks = [];
            if (! empty($q['expect_not_covered'])) {
                $checks['says_not_covered'] = $a['covered'] === false;
            } else {
                $checks['covered'] = $a['covered'] !== false;
                $checks['cites_evidence'] = count($a['evidence']) > 0;
            }
            if ($mode === 'book') {
                $checks['no_inference_in_book_mode'] = count($a['inference']) === 0;
            }
            $checks['valid_json'] = empty($a['parse_error']);
            if ($retrievalHit !== null) {
                $checks['retrieval_hit'] = $retrievalHit;
            }

            $passed = ! in_array(false, $checks, true);

            $rows[] = [
                $q['id'],
                $mode,
                $retrievalHit === null ? '-' : ($retrievalHit ? 'yes' : 'NO'),
                $passed ? 'pass' : 'FAIL: '.implode(', ', array_keys(array_filter($checks, fn ($v) => ! $v))),
                '₹'.$r['cost_inr'],
            ];

            $results[] = ['id' => $q['id'], 'question' => $q['question'], 'mode' => $mode, 'checks' => $checks, 'passed' => $passed, 'answer' => $a, 'retrieved' => $r['retrieved']];
        }

        $this->table(['ID', 'Mode', 'Right pages retrieved', 'Result', 'Cost'], $rows);

        $passedCount = count(array_filter($results, fn ($r) => $r['passed']));
        $this->info("{$passedCount}/".count($results).' passed · total ≈ ₹'.round($totalCost, 2));
        $this->line('Automatic checks only catch structure. Read the answers too: a "pass" can still be wrong.');

        $path = 'eval/book-'.$book->id.'-'.now()->format('Ymd-His').'.json';
        Storage::put($path, json_encode([
            'book' => $book->only(['id', 'title', 'embedding_model', 'chunk_tokens', 'chunk_overlap']),
            'settings' => [
                'top_k' => config('rag.retrieval.top_k'),
                'max_distance' => config('rag.retrieval.max_distance'),
                'chat_driver' => config('rag.chat.driver'),
                'model' => config('rag.chat.'.config('rag.chat.driver').'.model'),
            ],
            'passed' => $passedCount,
            'total' => count($results),
            'cost_inr' => round($totalCost, 4),
            'results' => $results,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->line("Saved to storage/app/private/{$path}");

        return self::SUCCESS;
    }
}
