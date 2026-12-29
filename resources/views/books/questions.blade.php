@extends('layouts.app')
@section('title', 'History: '.$book->title)

@section('content')
@include('partials.book-nav')

<form class="row" method="get" action="{{ route('books.questions', $book) }}">
    <select name="source" style="width:auto">
        <option value="">All sources</option>
        @foreach (['web', 'cli', 'eval'] as $source)
            <option value="{{ $source }}" @selected(request('source') === $source)>{{ $source }}</option>
        @endforeach
    </select>
    <select name="rating" style="width:auto">
        <option value="">Any rating</option>
        <option value="1" @selected(request('rating') === '1')>Rated right</option>
        <option value="-1" @selected(request('rating') === '-1')>Rated wrong</option>
    </select>
    <button class="secondary">Filter</button>
</form>

@forelse ($questions as $q)
    <div class="card">
        <div class="muted">
            {{ $q->created_at->format('M j, H:i') }} · {{ $q->mode }} mode · {{ $q->source }} · {{ $q->model }}
            · {{ $q->input_tokens }} in / {{ $q->output_tokens }} out · ₹{{ number_format($q->cost_inr, 4) }} · {{ $q->latency_ms }} ms
            @if ($q->rating === 1) <span class="badge pass">rated right</span> @elseif ($q->rating === -1) <span class="badge fail">rated wrong</span> @endif
        </div>
        <p><b>{{ $q->question }}</b></p>
        <p>{{ $q->answer['answer'] ?? '' }}</p>
        @if (($q->answer['covered'] ?? null) === false)<span class="badge queued">not covered by the book</span>@endif
        @if (!empty($q->answer['parse_error']))<span class="badge fail">invalid JSON</span>@endif
        @foreach ($q->answer['inference'] ?? [] as $inference)
            <p class="inference">Inference: {{ is_string($inference) ? $inference : json_encode($inference) }}</p>
        @endforeach
        <details>
            <summary>Evidence, retrieved pages and raw reply</summary>
            <ul>
                @foreach ($q->answer['evidence'] ?? [] as $e)
                    <li>Excerpt {{ $e['excerpt'] ?? '?' }}, p. {{ $e['page'] ?? '?' }}: {{ $e['point'] ?? '' }}</li>
                @endforeach
            </ul>
            <p class="muted">Retrieved: {{ collect($q->retrieved)->map(fn ($r) => 'p.'.$r['page_start'].($r['pinned'] ? ' (pinned)' : ' d='.$r['distance']))->implode(' · ') }}</p>
            @if (!empty($q->answer['details']))<pre>{{ json_encode($q->answer['details'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>@endif
            <pre>{{ $q->raw_answer }}</pre>
        </details>
    </div>
@empty
    <div class="card empty">No questions yet. <a href="{{ route('ask', ['book' => $book->id]) }}">Ask one.</a></div>
@endforelse

{{ $questions->links('partials.pagination') }}
@endsection
