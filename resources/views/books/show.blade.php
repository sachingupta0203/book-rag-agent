@extends('layouts.app')
@section('title', $book->title)

@section('content')
@include('partials.book-nav')

@if ($book->isBusy())
    <div class="card">
        <b>{{ $book->status === 'queued' ? 'Waiting for a worker...' : 'Embedding chunks...' }}</b>
        @if ($book->chunks_total)
            <span class="muted">{{ $book->chunks_done }} / {{ $book->chunks_total }}</span>
            <div class="bar" style="margin-top:8px"><i style="width: {{ $book->progressPercent() }}%"></i></div>
        @endif
    </div>
    @include('partials.worker-hint')
@endif

@if ($book->status === 'failed')
    <div class="flash error"><b>Ingest failed:</b> {{ $book->error }}</div>
@endif

<div class="grid">
    <div class="stat"><b>{{ $chunks->total() }}</b><span>{{ request('find') || request('pinned') ? 'matching chunks' : 'chunks' }}</span></div>
    <div class="stat"><b>{{ $pinnedCount }}</b><span>pinned</span></div>
    <div class="stat"><b>{{ $questionCount }}</b><span>questions asked</span></div>
    <div class="stat"><b>₹{{ number_format($spent, 2) }}</b><span>spent on answers</span></div>
</div>

<details class="card" style="margin-top:16px">
    <summary>Edit title, author and instructions · re-ingest · delete</summary>
    <form class="stack" method="post" action="{{ route('books.update', $book) }}" style="margin-top:12px">
        @csrf @method('patch')
        <div class="grid">
            <div><label>Title</label><input type="text" name="title" value="{{ old('title', $book->title) }}" required></div>
            <div><label>Author</label><input type="text" name="author" value="{{ old('author', $book->author) }}"></div>
        </div>
        <div>
            <label>Book-specific instructions <span class="hint">added to the system prompt of every question</span></label>
            <textarea name="instructions" rows="10">{{ old('instructions', $book->instructions) }}</textarea>
            @if ($presets)
                <div class="hint">Presets in prompts/: {{ implode(', ', array_keys($presets)) }}</div>
            @endif
        </div>
        <div><button type="submit">Save</button></div>
    </form>
    <hr style="border:0;border-top:1px solid var(--line);margin:16px 0">
    <div class="row">
        <form method="post" action="{{ route('books.reingest', $book) }}">
            @csrf
            <button class="secondary" @disabled(! $book->file_path || $book->isBusy())>Re-ingest with current settings</button>
        </form>
        <form method="post" action="{{ route('books.destroy', $book) }}" onsubmit="return confirm('Delete this book, its chunks, questions and evals?')">
            @csrf @method('delete')
            <button class="danger">Delete book</button>
        </form>
    </div>
    <p class="hint">
        Source: {{ $book->source_file }} · stored {{ $book->chunk_tokens }}/{{ $book->chunk_overlap }} chunk tokens/overlap,
        current .env says {{ config('rag.chunking.target_tokens') }}/{{ config('rag.chunking.overlap_tokens') }}.
        @unless ($book->file_path) Re-ingest is only available for books uploaded here. @endunless
    </p>
</details>

<h2>Chunks</h2>
<form class="row" method="get" action="{{ route('books.show', $book) }}">
    <input type="text" name="find" value="{{ request('find') }}" placeholder="Find text in chunks" style="width:280px">
    <label class="row" style="font-weight:400"><input type="checkbox" name="pinned" value="1" @checked(request('pinned'))> Pinned only</label>
    <button class="secondary">Filter</button>
    @if (request('find') || request('pinned'))<a href="{{ route('books.show', $book) }}">Clear</a>@endif
</form>
<p class="hint">Pin the 1-3 chunks that define the book's framework (e.g. the summary of all four colours) so every answer sees them.</p>

@forelse ($chunks as $chunk)
    <div class="card">
        <div class="row" style="justify-content: space-between">
            <span class="muted">
                #{{ $chunk->id }} · {{ $chunk->chapter ?? 'no chapter' }} · {{ $chunk->pagesLabel() }} · {{ $chunk->token_count }} tokens
                @if ($chunk->is_pinned) <span class="badge pinned">pinned</span> @endif
            </span>
            <form method="post" action="{{ route('chunks.pin', $chunk) }}">
                @csrf
                <button class="small secondary">{{ $chunk->is_pinned ? 'Unpin' : 'Pin' }}</button>
            </form>
        </div>
        <p style="margin-bottom:0">{{ \Illuminate\Support\Str::limit($chunk->content, 320) }}</p>
        @if (mb_strlen($chunk->content) > 320)
            <details><summary>Full chunk</summary><pre>{{ $chunk->content }}</pre></details>
        @endif
    </div>
@empty
    <div class="card empty">{{ $book->isReady() ? 'No chunks match.' : 'Chunks appear here once ingesting finishes.' }}</div>
@endforelse

{{ $chunks->links('partials.pagination') }}
@endsection
