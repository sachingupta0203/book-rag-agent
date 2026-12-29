<?php

namespace App\Console\Commands;

use App\Models\Book;
use App\Models\Question;
use App\Rag\Cost;
use Illuminate\Console\Command;

class BookCosts extends Command
{
    protected $signature = 'book:costs';

    protected $description = 'Estimated spend so far, from the logged token counts';

    public function handle(): int
    {
        $rows = Question::selectRaw('book_id, model, source, count(*) as n, sum(input_tokens) as input, sum(output_tokens) as output, sum(cost_inr) as cost, avg(latency_ms) as latency')
            ->groupBy('book_id', 'model', 'source')
            ->get();

        $this->table(['Book', 'Model', 'Source', 'Questions', 'Input tokens', 'Output tokens', '≈ ₹', 'Avg ms'],
            $rows->map(fn ($r) => [$r->book_id, $r->model, $r->source, $r->n, $r->input, $r->output, round($r->cost, 2), (int) $r->latency]));

        $embedding = Book::sum('embedding_tokens');
        $this->line("Embeddings for ingest: {$embedding} tokens ≈ ₹".Cost::embeddingInr((int) $embedding));
        $this->line('Total ≈ ₹'.round($rows->sum('cost') + Cost::embeddingInr((int) $embedding), 2).' (estimate; your provider dashboards have the real numbers)');

        return self::SUCCESS;
    }
}
