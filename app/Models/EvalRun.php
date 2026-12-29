<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EvalRun extends Model
{
    protected $fillable = [
        'book_id', 'name', 'status', 'error', 'questions', 'settings', 'results',
        'passed', 'total', 'done', 'cost_inr',
    ];

    protected function casts(): array
    {
        return [
            'questions' => 'array',
            'settings' => 'array',
            'results' => 'array',
            'cost_inr' => 'float',
        ];
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function isBusy(): bool
    {
        return in_array($this->status, ['queued', 'running'], true);
    }
}
