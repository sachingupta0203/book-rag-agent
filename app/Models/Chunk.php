<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Chunk extends Model
{
    protected $fillable = [
        'book_id', 'chapter', 'page_start', 'page_end', 'chunk_index',
        'content', 'token_count', 'is_pinned',
    ];

    // The embedding is huge (1536 floats) and only Postgres needs it, so keep it out of
    // normal queries and JSON. Inserts and similarity search use raw SQL (see Ingestor, Retriever).
    protected $hidden = ['embedding'];

    protected function casts(): array
    {
        return ['is_pinned' => 'boolean'];
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function pagesLabel(): string
    {
        return $this->page_start === $this->page_end
            ? "p. {$this->page_start}"
            : "pp. {$this->page_start}-{$this->page_end}";
    }
}
