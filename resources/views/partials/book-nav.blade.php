<h1>{{ $book->title }}</h1>
<p class="lead">
    @if ($book->author) {{ $book->author }} · @endif
    <span class="badge {{ $book->status }}">{{ $book->status }}</span>
    · {{ $book->embedding_model }} · {{ $book->chunk_tokens }}-token chunks
</p>
<nav class="subnav">
    <a href="{{ route('books.show', $book) }}" @class(['on' => request()->routeIs('books.show')])>Overview &amp; chunks</a>
    <a href="{{ route('books.search', $book) }}" @class(['on' => request()->routeIs('books.search')])>Search test</a>
    <a href="{{ route('ask', ['book' => $book->id]) }}">Ask</a>
    <a href="{{ route('books.questions', $book) }}" @class(['on' => request()->routeIs('books.questions')])>Question history</a>
    <a href="{{ route('evals.index', $book) }}" @class(['on' => request()->routeIs('evals.*')])>Evals</a>
</nav>
