@extends('layouts.app')
@section('title', 'Ask')

@section('content')
<h1>Ask a book</h1>
<p class="lead"><b>Book only</b> answers strictly from the retrieved pages. <b>Beyond the book</b> applies the book's ideas to new situations and lists its own reasoning separately.</p>

@if ($books->isEmpty())
    <div class="card empty">
        @if ($busy)
            A book is still being ingested. <a href="{{ route('books.index') }}">See progress.</a>
        @else
            No books yet. <a href="{{ route('books.index') }}">Upload one</a> to start.
        @endif
    </div>
@else
<div class="card">
    <form id="ask" class="stack">
        <div class="row">
            <select name="book" style="width:auto">
                @foreach ($books as $book)
                    <option value="{{ $book->id }}" @selected($selected === $book->id)>{{ $book->title }}@if ($book->author) ({{ $book->author }})@endif</option>
                @endforeach
            </select>
            <label class="row" style="font-weight:400"><input type="radio" name="mode" value="book" checked> Book only</label>
            <label class="row" style="font-weight:400"><input type="radio" name="mode" value="beyond"> Beyond the book</label>
        </div>
        <textarea name="question" placeholder="Describe a habit or a person, or ask about the book" required maxlength="2000"></textarea>
        <div class="row"><button type="submit">Ask</button><span class="hint">Ctrl + Enter to send</span></div>
    </form>
</div>
@endif

<div id="answers"></div>
@endsection

@push('scripts')
<script>
const token = document.querySelector('meta[name=csrf-token]').content;
const form = document.getElementById('ask');
const answers = document.getElementById('answers');

function el(tag, attrs = {}, text = '') {
    const node = document.createElement(tag);
    Object.assign(node, attrs);
    if (text) node.textContent = text;
    return node;
}

async function postJson(url, body) {
    const response = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
        body: JSON.stringify(body),
    });
    let json = {};
    try { json = await response.json(); } catch (e) {}
    return { response, json };
}

form?.querySelector('textarea').addEventListener('keydown', (event) => {
    if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) form.requestSubmit();
});

form?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const data = new FormData(form);
    const button = form.querySelector('button');
    button.disabled = true;

    const card = el('div', { className: 'card' });
    card.append(el('div', { className: 'muted' }, `${data.get('mode') === 'beyond' ? 'Beyond the book' : 'Book only'} · ${form.book.selectedOptions[0].text}`));
    const asked = el('p');
    asked.append(el('b', {}, data.get('question')));
    card.append(asked);
    const waiting = el('div', { className: 'muted' }, 'Searching the book and asking the model...');
    card.append(waiting);
    answers.prepend(card);

    try {
        const { response, json } = await postJson(`/books/${data.get('book')}/ask`, { question: data.get('question'), mode: data.get('mode') });
        waiting.remove();

        if (!response.ok) {
            const message = response.status === 429
                ? 'Too many questions in a minute (limit 20). Wait a moment.'
                : (json.error || json.message || `Request failed (${response.status})`);
            card.append(el('div', { className: 'flash error' }, message));
            return;
        }

        form.question.value = '';
        const a = json.answer;
        card.append(el('p', {}, a.answer));
        if (a.covered === false) card.append(el('span', { className: 'badge queued' }, 'not covered by the book'));
        if (a.parse_error) card.append(el('div', { className: 'flash warn' }, 'The model did not return valid JSON, so this is its raw reply.'));

        if (a.evidence.length) {
            const list = el('ul');
            a.evidence.forEach(e => list.append(el('li', {}, `Excerpt ${e.excerpt ?? '?'}, p. ${e.page ?? '?'}: ${e.point ?? ''}`)));
            card.append(list);
        }
        a.inference.forEach(i => card.append(el('p', { className: 'inference' }, `Inference: ${typeof i === 'string' ? i : JSON.stringify(i)}`)));

        if (Object.keys(a.details || {}).length) {
            card.append(el('pre', {}, JSON.stringify(a.details, null, 2)));
        }

        const chunks = el('details');
        chunks.append(el('summary', {}, `Retrieved ${json.retrieved.length} chunks`));
        json.retrieved.forEach(c => chunks.append(el('p', {},
            `${c.pinned ? 'pinned' : 'distance ' + c.distance} · pp. ${c.page_start}-${c.page_end} · ${c.preview}...`)));
        card.append(chunks);

        card.append(el('div', { className: 'muted' },
            `${json.model} · ${json.input_tokens} in / ${json.output_tokens} out tokens · ≈ ₹${json.cost_inr} · ${json.latency_ms} ms`));

        const rate = el('div', { className: 'row muted' }, 'Was this right? ');
        [[1, 'Yes'], [-1, 'No']].forEach(([value, label]) => {
            const b = el('button', { type: 'button', className: 'small secondary' }, label);
            b.onclick = async () => {
                await postJson(`/questions/${json.question_id}/rate`, { rating: value });
                rate.textContent = 'Saved. Filter by rating in Question history.';
            };
            rate.append(b);
        });
        card.append(rate);
    } catch (error) {
        waiting.remove();
        card.append(el('div', { className: 'flash error' }, 'Network error: ' + error));
    } finally {
        button.disabled = false;
    }
});
</script>
@endpush
