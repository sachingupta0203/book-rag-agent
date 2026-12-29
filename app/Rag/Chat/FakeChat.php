<?php

namespace App\Rag\Chat;

use App\Rag\Contracts\ChatClient;

/**
 * Offline stand-in for Claude: no reasoning, it just points at the first excerpt.
 * Lets you test ingest -> retrieve -> prompt -> parse -> log without spending anything.
 */
class FakeChat implements ChatClient
{
    public function complete(string $system, string $user, ?string $model = null): ChatResult
    {
        $hasExcerpt = preg_match('/^\[1\] \(.*?p+\. ?(\d+)/m', $user, $match) === 1;

        $answer = [
            'covered' => $hasExcerpt,
            'answer' => $hasExcerpt
                ? 'Fake answer: see excerpt 1. Switch RAG_CHAT_DRIVER to anthropic for a real one.'
                : "The book doesn't cover this.",
            'evidence' => $hasExcerpt ? [['excerpt' => 1, 'page' => (int) $match[1], 'point' => 'First retrieved excerpt']] : [],
            'inference' => [],
            'details' => (object) [],
        ];

        return new ChatResult(
            text: json_encode($answer, JSON_PRETTY_PRINT),
            model: 'fake',
            inputTokens: (int) ceil(strlen($system.$user) / 4),
            outputTokens: 60,
        );
    }

    public function defaultModel(): string
    {
        return 'fake';
    }

    public function beyondModel(): string
    {
        return 'fake';
    }
}
