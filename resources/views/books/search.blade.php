@extends('layouts.app')
@section('title', 'Search test: '.$book->title)

@section('content')
@include('partials.book-nav')

<p class="lead">Retrieval only, no AI answer and no chat cost. This shows which chunks a question would pull and how close they are. Most wrong answers start here.</p>

<form class="row" method="get" action="{{ route('books.search', $book) }}">
    <input type="text" name="q" value="{{ $q }}" placeholder="e.g. customer who wants every detail before deciding" style="width:460px" required>
    <label class="row" style="font-weight:400">top <input type="number" name="k" value="{{ $k }}" min="1" max="30" style="width:70px"></label>
    <button>Search</button>
</form>

@unless ($book->isReady())
    <div class="flash warn" style="margin-top:16px">This book is {{ $book->status }}. Search works once it is ready.</div>
@endunless

@if ($error)
    <div class="flash error" style="margin-top:16px">{{ $error }}</div>
@endif

@if ($rows)
    <table style="margin-top:16px">
        <thead><tr><th>#</th><th>Distance</th><th>Pages</th><th>Text</th></tr></thead>
        <tbody>
        @foreach ($rows as $i => $row)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>
                    <b>{{ number_format((float) $row->distance, 3) }}</b>
                    <div class="bar" style="width:80px"><i style="width: {{ max(0, min(100, (1 - $row->distance) * 100)) }}%"></i></div>
                </td>
                <td class="muted">{{ $row->page_start }}-{{ $row->page_end }}<br>{{ \Illuminate\Support\Str::limit((string) $row->chapter, 30) }}</td>
                <td>
                    {{ \Illuminate\Support\Str::limit($row->content, 260) }}
                    <details><summary>Full chunk #{{ $row->id }}</summary><pre>{{ $row->content }}</pre></details>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <p class="hint">Distance is cosine distance: 0 = same meaning, about 1 = unrelated. Pinned chunks are not shown here; they are added on top when you ask.</p>
@elseif ($q && $book->isReady() && ! $error)
    <div class="card empty" style="margin-top:16px">No chunks found.</div>
@endif
@endsection
