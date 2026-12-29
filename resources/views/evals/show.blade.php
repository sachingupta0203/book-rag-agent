@extends('layouts.app')
@section('title', $run->name)

@section('content')
@include('partials.book-nav')

<h2 style="margin-top:0">{{ $run->name }} <span class="badge {{ $run->status }}">{{ $run->status }}</span></h2>

<div class="grid">
    <div class="stat"><b>{{ $run->passed }}/{{ $run->total }}</b><span>passed</span></div>
    <div class="stat"><b>{{ $run->done }}/{{ $run->total }}</b><span>answered</span></div>
    <div class="stat"><b>₹{{ number_format($run->cost_inr, 2) }}</b><span>cost</span></div>
    <div class="stat"><b>{{ $run->settings['chunk_tokens'] ?? '?' }} / k={{ $run->settings['top_k'] ?? '?' }}</b><span>{{ $run->settings['model'] ?? '' }}</span></div>
</div>

@if ($run->isBusy())
    <div class="bar" style="margin-top:12px"><i style="width: {{ $run->total ? floor($run->done / $run->total * 100) : 0 }}%"></i></div>
    @include('partials.worker-hint')
@endif
@if ($run->status === 'failed')
    <div class="flash error" style="margin-top:12px"><b>Eval failed:</b> {{ $run->error }}</div>
@endif

<p class="hint">Automatic checks only test structure (covered, cited, no inference in book mode, valid JSON, right pages). Read the answers too: a pass can still be wrong.</p>

@foreach ($run->results ?? [] as $r)
    <div class="card">
        <div class="row" style="justify-content: space-between">
            <b>{{ $r['id'] }} · {{ $r['mode'] }}</b>
            <span class="badge {{ $r['passed'] ? 'pass' : 'fail' }}">{{ $r['passed'] ? 'pass' : 'fail: '.implode(', ', $r['failed_checks']) }}</span>
        </div>
        <p class="muted" style="margin:4px 0">{{ $r['question'] }}</p>
        <p>{{ $r['answer']['answer'] ?? '' }}</p>
        <div class="muted">
            Retrieved pages: {{ collect($r['retrieved'])->map(fn ($c) => $c['page_start'].($c['pinned'] ? '*' : ''))->implode(', ') }}
            @if ($r['retrieval_hit'] !== null) · right pages: {{ $r['retrieval_hit'] ? 'yes' : 'no' }} @endif
            · ₹{{ $r['cost_inr'] }}
        </div>
        @foreach ($r['answer']['inference'] ?? [] as $inference)
            <p class="inference">Inference: {{ is_string($inference) ? $inference : json_encode($inference) }}</p>
        @endforeach
    </div>
@endforeach

<p><a href="{{ route('evals.index', $book) }}">Back to evals</a></p>
@endsection
