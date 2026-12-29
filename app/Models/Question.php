<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Question extends Model
{
    protected $fillable = [
        'book_id', 'question', 'mode', 'retrieved', 'answer', 'raw_answer', 'model',
        'input_tokens', 'output_tokens', 'cost_inr', 'latency_ms', 'rating', 'source',
    ];

    protected function casts(): array
    {
        return [
            'retrieved' => 'array',
            'answer' => 'array',
            'cost_inr' => 'float',
        ];
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }
}
