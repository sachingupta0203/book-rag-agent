<?php

namespace App\Rag;

/**
 * pgvector accepts vectors as text like '[0.1,0.2,0.3]' and you cast with ::vector in SQL.
 */
final class Vector
{
    /** @param list<float> $values */
    public static function literal(array $values): string
    {
        return '['.implode(',', array_map(fn ($v) => sprintf('%.8F', $v), $values)).']';
    }
}
