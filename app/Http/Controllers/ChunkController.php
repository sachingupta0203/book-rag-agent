<?php

namespace App\Http\Controllers;

use App\Models\Chunk;
use Illuminate\Http\RedirectResponse;

class ChunkController extends Controller
{
    public function pin(Chunk $chunk): RedirectResponse
    {
        $chunk->update(['is_pinned' => ! $chunk->is_pinned]);

        return back()->with('ok', $chunk->is_pinned
            ? "Pinned chunk #{$chunk->id}: it is now sent with every question (about {$chunk->token_count} extra input tokens each)."
            : "Unpinned chunk #{$chunk->id}.");
    }
}
