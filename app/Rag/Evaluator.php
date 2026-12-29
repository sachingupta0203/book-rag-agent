<?php

namespace App\Rag;

use App\Models\Book;
use Closure;

/**
 * Runs a fixed set of questions and scores them, so you can change one setting
 * (chunk size, top_k, model, prompt) and see whether things got better or worse.
 * Used by `book:eval` and by the Evals page (through RunEvalJob).
 */
class Evaluator
{
    public function __construct(private readonly BookAgent $agent) {}

    /**
     * @param  list<array{id: string, question: string, mode?: string, expected_pages?: list<int>, expect_not_covered?: bool}>  $questions
     * @param  Closure(int $done, array $result): void|null  $progress
     * @return array{passed: int, total: int, cost_inr: float, settings: array, results: list<array>}
     */
    public function run(Book $book, array $questions, ?Closure $progress = null): array
    {
        $results = [];
        $cost = 0.0;

        foreach (array_values($questions) as $i => $q) {
            $result = $this->score($book, $q);
            $results[] = $result;
            $cost += $result['cost_inr'];
            $progress?->__invoke($i + 1, $result);
        }

        return [
            'passed' => count(array_filter($results, fn ($r) => $r['passed'])),
            'total' => count($results),
            'cost_inr' => round($cost, 4),
            'settings' => self::settings($book),
            'results' => $results,
        ];
    }

    public function score(Book $book, array $q): array
    {
        $mode = $q['mode'] ?? 'book';
        $r = $this->agent->ask($book, $q['question'], $mode, 'eval');
        $a = $r['answer'];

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

        return [
            'id' => $q['id'],
            'question' => $q['question'],
            'mode' => $mode,
            'checks' => $checks,
            'retrieval_hit' => $retrievalHit,
            'passed' => ! in_array(false, $checks, true),
            'failed_checks' => array_keys(array_filter($checks, fn ($v) => ! $v)),
            'answer' => $a,
            'retrieved' => $r['retrieved'],
            'cost_inr' => $r['cost_inr'],
            'question_id' => $r['question_id'],
        ];
    }

    public static function settings(Book $book): array
    {
        $driver = config('rag.chat.driver');

        return [
            'embedding_model' => $book->embedding_model,
            'chunk_tokens' => $book->chunk_tokens,
            'chunk_overlap' => $book->chunk_overlap,
            'top_k' => config('rag.retrieval.top_k'),
            'max_distance' => config('rag.retrieval.max_distance'),
            'chat_driver' => $driver,
            'model' => config("rag.chat.{$driver}.model"),
        ];
    }

    /**
     * Validates a decoded question list. Returns error messages (empty = valid).
     */
    public static function validate(mixed $questions): array
    {
        if (! is_array($questions) || ! array_is_list($questions) || $questions === []) {
            return ['The questions must be a non-empty JSON list, like the example.'];
        }

        $errors = [];
        foreach ($questions as $i => $q) {
            $n = $i + 1;
            if (! is_array($q) || empty($q['id']) || empty($q['question'])) {
                $errors[] = "Question {$n} needs an \"id\" and a \"question\".";

                continue;
            }
            if (isset($q['mode']) && ! in_array($q['mode'], PromptBuilder::MODES, true)) {
                $errors[] = "Question {$n} has mode \"{$q['mode']}\"; use book or beyond.";
            }
            if (isset($q['expected_pages']) && (! is_array($q['expected_pages']) || array_filter($q['expected_pages'], fn ($p) => ! is_int($p)))) {
                $errors[] = "Question {$n}: expected_pages must be a list of page numbers.";
            }
        }

        return $errors;
    }
}
