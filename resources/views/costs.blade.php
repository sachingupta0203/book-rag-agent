@extends('layouts.app')
@section('title', 'Costs')

@section('content')
<h1>Costs</h1>
<p class="lead">Estimated from logged token counts and the prices in <code>.env</code>. Your provider dashboards show the real bill.</p>

<div class="grid">
    <div class="stat"><b>₹{{ number_format($chatCost + $embeddingCost, 2) }}</b><span>total estimate</span></div>
    <div class="stat"><b>₹{{ number_format($chatCost, 2) }}</b><span>answers ({{ $questions }} questions)</span></div>
    <div class="stat"><b>₹{{ number_format($perQuestion, 3) }}</b><span>per question, average</span></div>
    <div class="stat"><b>₹{{ number_format($embeddingCost, 3) }}</b><span>embedding books</span></div>
</div>

<h2>Answers by book and model</h2>
@if ($byModel->isEmpty())
    <div class="card empty">No questions asked yet.</div>
@else
    <table>
        <thead><tr><th>Book</th><th>Model</th><th>Source</th><th>Questions</th><th>Input tokens</th><th>Output tokens</th><th>≈ ₹</th><th>Avg time</th></tr></thead>
        <tbody>
        @foreach ($byModel as $row)
            <tr>
                <td>{{ $row->title }}</td><td>{{ $row->model }}</td><td>{{ $row->source }}</td><td>{{ $row->n }}</td>
                <td>{{ number_format($row->input) }}</td><td>{{ number_format($row->output) }}</td>
                <td>{{ number_format($row->cost, 2) }}</td><td>{{ number_format($row->latency / 1000, 1) }} s</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <p class="hint">Input tokens are usually most of the bill: every question sends the retrieved chunks plus pinned ones.</p>
@endif

<h2>Embeddings</h2>
<table>
    <thead><tr><th>Book</th><th>Model</th><th>Tokens</th><th>≈ ₹</th></tr></thead>
    <tbody>
    @foreach ($books as $book)
        <tr><td>{{ $book->title }}</td><td>{{ $book->embedding_model }}</td><td>{{ number_format($book->embedding_tokens) }}</td><td>{{ number_format(\App\Rag\Cost::embeddingInr((int) $book->embedding_tokens), 3) }}</td></tr>
    @endforeach
    </tbody>
</table>

<p class="hint">
    Prices used (USD per million tokens): embeddings {{ $pricing['embedding_per_mtok'] }}, input {{ $pricing['input_per_mtok'] }}, output {{ $pricing['output_per_mtok'] }} · $1 = ₹{{ $pricing['usd_to_inr'] }}.
    If you switch models, update RAG_PRICE_* in .env.
</p>
@endsection
