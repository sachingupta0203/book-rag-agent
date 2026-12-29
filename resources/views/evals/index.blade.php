@extends('layouts.app')
@section('title', 'Evals: '.$book->title)

@section('content')
@include('partials.book-nav')

<p class="lead">Run the same questions after every change (chunk size, top_k, model, instructions) and compare the scores. Each question is a real, billed call when real drivers are on.</p>

@if ($runs->isNotEmpty())
    <table>
        <thead><tr><th>Run</th><th>Status</th><th>Score</th><th>Settings</th><th>Cost</th><th>When</th></tr></thead>
        <tbody>
        @foreach ($runs as $run)
            <tr>
                <td><a href="{{ route('evals.show', $run) }}">{{ $run->name }}</a></td>
                <td><span class="badge {{ $run->status }}">{{ $run->status }}</span> @if ($run->isBusy()) <span class="muted">{{ $run->done }}/{{ $run->total }}</span> @endif</td>
                <td>{{ $run->passed }}/{{ $run->total }}</td>
                <td class="muted">{{ $run->settings['chunk_tokens'] ?? '?' }} tok · k={{ $run->settings['top_k'] ?? '?' }} · {{ $run->settings['model'] ?? '?' }}</td>
                <td>₹{{ number_format($run->cost_inr, 2) }}</td>
                <td class="muted">{{ $run->created_at->diffForHumans() }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif

<h2>New run</h2>
<div class="card">
    <form class="stack" method="post" action="{{ route('evals.store', $book) }}">
        @csrf
        <div><label>Name <span class="hint">optional, e.g. "600 tokens, k=5, Haiku"</span></label><input type="text" name="name" value="{{ old('name') }}"></div>
        <div>
            <label>Questions (JSON) <span class="hint">pre-filled with your last run or the example set</span></label>
            <textarea class="code" name="questions" spellcheck="false">{{ $json }}</textarea>
            <div class="hint">
                Each item: <code>id</code>, <code>question</code>, optional <code>mode</code> (book | beyond),
                <code>expected_pages</code> (page numbers from your copy, to score retrieval) and
                <code>expect_not_covered</code> (true when the right answer is "the book doesn't cover this").
            </div>
        </div>
        <div><button @disabled(! $book->isReady())>Run eval</button></div>
    </form>
</div>
@include('partials.worker-hint')
@endsection
