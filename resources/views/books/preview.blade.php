@extends('layouts.app')
@section('title', 'Preview: '.$data['title'])

@section('content')
<h1>Preview: {{ $data['title'] }}</h1>
<p class="lead">This is steps 1 and 2 only (extract and chunk). Nothing has been sent to an API yet.</p>

<div class="grid">
    <div class="stat"><b>{{ $pages }}</b><span>pages @if ($emptyPages) ({{ $emptyPages }} empty) @endif</span></div>
    <div class="stat"><b>{{ count($chunks) }}</b><span>chunks</span></div>
    <div class="stat"><b>{{ number_format($tokens) }}</b><span>tokens (estimated)</span></div>
    <div class="stat"><b>₹{{ number_format($embeddingCost, 2) }}</b><span>to embed with {{ $embeddingModel }}</span></div>
</div>

@if ($emptyPages > $pages / 3)
    <div class="flash warn" style="margin-top:16px">Many pages have no text. This may be a scanned PDF that needs OCR before ingesting.</div>
@endif

<div class="card" style="margin-top:16px">
    <form class="row" method="post" action="{{ route('books.store') }}">
        @csrf
        <input type="hidden" name="upload" value="{{ $upload }}">
        <input type="hidden" name="original_name" value="{{ $originalName }}">
        <input type="hidden" name="title" value="{{ $data['title'] }}">
        <input type="hidden" name="author" value="{{ $data['author'] ?? '' }}">
        <input type="hidden" name="preset" value="{{ $data['preset'] ?? '' }}">
        <input type="hidden" name="instructions" value="{{ $data['instructions'] ?? '' }}">
        <button type="submit">Looks right: ingest it</button>
        <a class="button secondary" href="{{ route('books.index') }}">Cancel</a>
    </form>
</div>

<h2>First chunks</h2>
<p class="muted">Check for junk (headers, page numbers, broken words) and whether chapters were detected.</p>
@foreach (array_slice($chunks, 0, 8) as $i => $chunk)
    <div class="card">
        <div class="muted">#{{ $i }} · {{ $chunk['chapter'] ?? 'no chapter detected' }} · pp. {{ $chunk['page_start'] }}-{{ $chunk['page_end'] }} · {{ $chunk['token_count'] }} tokens</div>
        <pre>{{ \Illuminate\Support\Str::limit($chunk['content'], 1200) }}</pre>
    </div>
@endforeach
@endsection
