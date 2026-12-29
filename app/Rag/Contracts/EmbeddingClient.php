<?php

namespace App\Rag\Contracts;

/**
 * Turns text into vectors. Texts with similar meaning get vectors that point
 * in similar directions, which is what makes "search by meaning" possible.
 */
interface EmbeddingClient
{
    /**
     * @param  list<string>  $texts
     * @return list<list<float>> one vector per input text, in the same order
     */
    public function embed(array $texts): array;

    /** Model name, stored on the book so you know how its vectors were made. */
    public function model(): string;

    /** Tokens billed so far by this client instance (0 for local models). */
    public function tokensUsed(): int;
}
