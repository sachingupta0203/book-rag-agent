<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Book extends Model
{
    protected $fillable = [
        'title', 'author', 'status', 'error', 'chunks_total', 'chunks_done',
        'source_file', 'file_path', 'instructions',
        'embedding_model', 'chunk_tokens', 'chunk_overlap', 'embedding_tokens',
    ];

    public const QUEUED = 'queued';

    public const PROCESSING = 'processing';

    public const READY = 'ready';

    public const FAILED = 'failed';

    public function isReady(): bool
    {
        return $this->status === self::READY;
    }

    public function isBusy(): bool
    {
        return in_array($this->status, [self::QUEUED, self::PROCESSING], true);
    }

    public function progressPercent(): int
    {
        return $this->chunks_total > 0 ? (int) floor($this->chunks_done / $this->chunks_total * 100) : 0;
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(Chunk::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }

    public function evalRuns(): HasMany
    {
        return $this->hasMany(EvalRun::class);
    }
}
