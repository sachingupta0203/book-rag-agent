<?php

namespace App\Rag;

/**
 * Models are asked for JSON but sometimes wrap it in ```json fences or add a sentence
 * before it. Parse defensively and keep the raw text when parsing fails.
 */
class AnswerParser
{
    /** @return array<string, mixed> */
    public function parse(string $text): array
    {
        $clean = trim($text);
        $clean = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $clean);

        $decoded = json_decode($clean, true);

        if (! is_array($decoded)) {
            // Fall back to the outermost {...} block, if any.
            $start = strpos($clean, '{');
            $end = strrpos($clean, '}');
            if ($start !== false && $end !== false && $end > $start) {
                $decoded = json_decode(substr($clean, $start, $end - $start + 1), true);
            }
        }

        if (! is_array($decoded)) {
            return [
                'covered' => null,
                'answer' => $text,
                'evidence' => [],
                'inference' => [],
                'details' => [],
                'parse_error' => true,
            ];
        }

        return [
            'covered' => $decoded['covered'] ?? null,
            'answer' => (string) ($decoded['answer'] ?? ''),
            'evidence' => array_values((array) ($decoded['evidence'] ?? [])),
            'inference' => array_values((array) ($decoded['inference'] ?? [])),
            'details' => (array) ($decoded['details'] ?? []),
        ];
    }
}
