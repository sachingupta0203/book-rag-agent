<?php

namespace App\Console\Commands;

use App\Models\Book;
use RuntimeException;

trait ResolvesBook
{
    private function book(string $idOrTitle): Book
    {
        $book = ctype_digit($idOrTitle)
            ? Book::find((int) $idOrTitle)
            : Book::where('title', 'ilike', "%{$idOrTitle}%")->latest()->first();

        if (! $book) {
            throw new RuntimeException("No book found for \"{$idOrTitle}\". Run php artisan book:list.");
        }

        return $book;
    }
}
