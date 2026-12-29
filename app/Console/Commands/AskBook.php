<?php

namespace App\Console\Commands;

use App\Rag\BookAgent;
use Illuminate\Console\Command;

class AskBook extends Command
{
    use ResolvesBook;

    protected $signature = 'book:ask {book} {question} {--mode=book : book | beyond} {--show-prompt : Print exactly what was sent to the model}';

    protected $description = 'Ask a question and get a cited answer';

    public function handle(BookAgent $agent): int
    {
        $result = $agent->ask($this->book($this->argument('book')), $this->argument('question'), $this->option('mode'), 'cli');

        if ($this->option('show-prompt')) {
            $this->comment('--- system ---');
            $this->line($result['prompt']['system']);
            $this->comment('--- user ---');
            $this->line($result['prompt']['user']);
            $this->comment('--------------');
        }

        $a = $result['answer'];
        $this->newLine();
        $this->info($a['answer']);

        foreach ($a['evidence'] as $e) {
            $this->line('  • excerpt '.($e['excerpt'] ?? '?').', p. '.($e['page'] ?? '?').': '.($e['point'] ?? ''));
        }
        foreach ($a['inference'] as $i) {
            $this->warn('  [inference] '.(is_string($i) ? $i : json_encode($i)));
        }
        if ($a['details']) {
            $this->line(json_encode($a['details'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }
        if (! empty($a['parse_error'])) {
            $this->error('The model did not return valid JSON. Raw text shown above.');
        }

        $this->newLine();
        $this->line(sprintf(
            '%s · %d in / %d out tokens · ≈ ₹%s · %d ms · pages retrieved: %s',
            $result['model'], $result['input_tokens'], $result['output_tokens'], $result['cost_inr'], $result['latency_ms'],
            implode(', ', array_map(fn ($r) => $r['page_start'].($r['pinned'] ? '*' : ''), $result['retrieved'])),
        ));

        return self::SUCCESS;
    }
}
