<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Book extends Model
{
    protected $fillable = [
        'title', 'author', 'source_file', 'instructions',
        'embedding_model', 'chunk_tokens', 'chunk_overlap', 'embedding_tokens',
    ];

    public function chunks(): HasMany
    {
        return $this->hasMany(Chunk::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }
}
