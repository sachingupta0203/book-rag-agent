<?php

namespace App\Rag;

/** Estimated cost in rupees from token counts, using the prices in config/rag.php. */
final class Cost
{
    public static function chatInr(int $inputTokens, int $outputTokens): float
    {
        $p = config('rag.pricing');
        $usd = $inputTokens / 1_000_000 * $p['input_per_mtok'] + $outputTokens / 1_000_000 * $p['output_per_mtok'];

        return round($usd * $p['usd_to_inr'], 4);
    }

    public static function embeddingInr(int $tokens): float
    {
        $p = config('rag.pricing');

        return round($tokens / 1_000_000 * $p['embedding_per_mtok'] * $p['usd_to_inr'], 4);
    }
}
