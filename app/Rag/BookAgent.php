<?php

namespace App\Rag;

use App\Models\Book;
use App\Models\Question;
use App\Rag\Contracts\ChatClient;
use InvalidArgumentException;

/**
 * The whole question flow in one place:
 * question -> retrieve chunks -> build prompt -> call model -> parse JSON -> log.
 */
class BookAgent
{
    public function __construct(
        private readonly Retriever $retriever,
        private readonly PromptBuilder $prompts,
        private readonly ChatClient $chat,
        private readonly AnswerParser $parser,
    ) {}

    /**
     * @return array{question_id: int, answer: array, retrieved: array, model: string, input_tokens: int, output_tokens: int, cost_inr: float, latency_ms: int, prompt: array}
     */
    public function ask(Book $book, string $question, string $mode = 'book', string $source = 'web'): array
    {
        if (! in_array($mode, PromptBuilder::MODES, true)) {
            throw new InvalidArgumentException('Mode must be one of: '.implode(', ', PromptBuilder::MODES));
        }

        $started = hrtime(true);

        $chunks = $this->retriever->retrieve($book, $question);
        $prompt = $this->prompts->build($book, $question, $mode, $chunks);

        $model = $mode === 'beyond' ? $this->chat->beyondModel() : $this->chat->defaultModel();
        $result = $this->chat->complete($prompt['system'], $prompt['user'], $model);

        $answer = $this->parser->parse($result->text);
        $latency = (int) ((hrtime(true) - $started) / 1_000_000);
        $cost = Cost::chatInr($result->inputTokens, $result->outputTokens);

        $retrieved = array_map(fn ($c) => [
            'id' => $c->id,
            'chapter' => $c->chapter,
            'page_start' => $c->page_start,
            'page_end' => $c->page_end,
            'distance' => $c->distance !== null ? round((float) $c->distance, 4) : null,
            'pinned' => (bool) $c->is_pinned,
            'preview' => mb_substr($c->content, 0, 160),
        ], $chunks);

        $log = Question::create([
            'book_id' => $book->id,
            'question' => $question,
            'mode' => $mode,
            'retrieved' => array_map(fn ($r) => array_diff_key($r, ['preview' => true]), $retrieved),
            'answer' => $answer,
            'raw_answer' => $result->text,
            'model' => $result->model,
            'input_tokens' => $result->inputTokens,
            'output_tokens' => $result->outputTokens,
            'cost_inr' => $cost,
            'latency_ms' => $latency,
            'source' => $source,
        ]);

        return [
            'question_id' => $log->id,
            'answer' => $answer,
            'retrieved' => $retrieved,
            'model' => $result->model,
            'input_tokens' => $result->inputTokens,
            'output_tokens' => $result->outputTokens,
            'cost_inr' => $cost,
            'latency_ms' => $latency,
            'prompt' => $prompt,
        ];
    }
}
