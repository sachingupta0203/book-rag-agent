<?php

namespace App\Rag\Contracts;

use App\Rag\Chat\ChatResult;

interface ChatClient
{
    public function complete(string $system, string $user, ?string $model = null): ChatResult;

    public function defaultModel(): string;

    /** Model to use for "beyond the book" mode (can be stronger than the default). */
    public function beyondModel(): string;
}
