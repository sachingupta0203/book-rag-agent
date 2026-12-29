<?php

namespace App\Jobs;

use App\Models\EvalRun;
use App\Rag\Evaluator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class RunEvalJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    public int $tries = 1; // never re-run a paid eval automatically

    public function __construct(public readonly int $runId) {}

    public function handle(Evaluator $evaluator): void
    {
        $run = EvalRun::with('book')->find($this->runId);

        if (! $run) {
            return;
        }

        $run->update(['status' => 'running', 'settings' => Evaluator::settings($run->book), 'total' => count($run->questions)]);

        $results = [];
        $summary = $evaluator->run($run->book, $run->questions, function (int $done, array $result) use ($run, &$results) {
            $results[] = $result;
            $run->update([
                'done' => $done,
                'results' => $results,
                'passed' => count(array_filter($results, fn ($r) => $r['passed'])),
                'cost_inr' => array_sum(array_column($results, 'cost_inr')),
            ]);
        });

        $run->update([
            'status' => 'done',
            'results' => $summary['results'],
            'passed' => $summary['passed'],
            'total' => $summary['total'],
            'cost_inr' => $summary['cost_inr'],
        ]);
    }

    public function failed(?Throwable $e): void
    {
        EvalRun::whereKey($this->runId)->update(['status' => 'failed', 'error' => $e?->getMessage() ?? 'The job failed.']);
    }
}
