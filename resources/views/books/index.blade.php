@extends('layouts.app')
@section('title', 'Books')

@section('content')
<h1>Books</h1>
<p class="lead">Upload a book you own. It is split into chunks, embedded and stored in pgvector.</p>

@if ($books->isEmpty())
    <div class="card empty">No books yet. Upload one below, or try <code>tests/Fixtures/sample-handbook.txt</code> first.</div>
@else
    <table>
        <thead>
            <tr><th>Title</th><th>Status</th><th>Chunks</th><th>Pinned</th><th>Questions</th><th>Embedding model</th><th>Added</th></tr>
        </thead>
        <tbody>
        @foreach ($books as $book)
            <tr>
                <td><a href="{{ route('books.show', $book) }}">{{ $book->title }}</a>@if ($book->author)<div class="muted">{{ $book->author }}</div>@endif</td>
                <td>
                    <span class="badge {{ $book->status }}">{{ $book->status }}</span>
                    @if ($book->status === 'processing' && $book->chunks_total)
                        <div class="bar" style="margin-top:6px"><i style="width: {{ $book->progressPercent() }}%"></i></div>
                    @endif
                </td>
                <td>{{ $book->chunks_count }}</td>
                <td>{{ $book->pinned_count }}</td>
                <td>{{ $book->questions_count }}</td>
                <td class="muted">{{ $book->embedding_model }}</td>
                <td class="muted">{{ $book->created_at->diffForHumans() }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif

<h2>Upload a book</h2>
<div class="card">
    <form class="stack" method="post" action="{{ route('books.store') }}" enctype="multipart/form-data">
        @csrf
        <div>
            <label>File <span class="hint">PDF, .txt or .md · PHP allows {{ $uploadLimit }}</span></label>
            <input type="file" name="file" accept=".pdf,.txt,.md" required>
            <div class="hint">Scanned PDFs need OCR first. In a .txt file, a form-feed character marks a new page.</div>
        </div>
        <div class="grid">
            <div><label>Title</label><input type="text" name="title" value="{{ old('title') }}" required maxlength="255"></div>
            <div><label>Author <span class="hint">optional</span></label><input type="text" name="author" value="{{ old('author') }}" maxlength="255"></div>
        </div>
        <div>
            <label>Book-specific instructions <span class="hint">optional, added to the system prompt</span></label>
            <select name="preset">
                <option value="">None</option>
                @foreach ($presets as $name => $text)
                    <option value="{{ $name }}" @selected(old('preset') === $name)>prompts/{{ $name }}.md</option>
                @endforeach
            </select>
            <div class="hint">Or write your own below (it overrides the preset). You can edit them later on the book page.</div>
            <textarea name="instructions" placeholder="e.g. When the question describes a person, put the colours in details...">{{ old('instructions') }}</textarea>
        </div>
        <div class="row">
            <button type="submit" formaction="{{ route('books.preview') }}" class="secondary">Preview chunks and cost first</button>
            <button type="submit">Upload and ingest</button>
        </div>
        <div class="hint">
            Chunks: {{ config('rag.chunking.target_tokens') }} tokens with {{ config('rag.chunking.overlap_tokens') }} overlap ·
            embeddings: {{ config('rag.embeddings.driver') }} ({{ config('rag.embeddings.dimensions') }} dims).
            Change these in <code>.env</code>.
        </div>
    </form>
</div>

@include('partials.worker-hint')
@endsection
