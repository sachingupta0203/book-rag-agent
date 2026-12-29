<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Book Q&amp;A agent</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 760px; margin: 32px auto; padding: 0 16px; color: #1f2328; }
        h1 { font-size: 20px; }
        form { display: grid; gap: 8px; margin-bottom: 24px; }
        textarea, select, button { font: inherit; padding: 8px; border: 1px solid #c9ccd1; border-radius: 6px; }
        textarea { min-height: 80px; }
        button { background: #1f2328; color: #fff; cursor: pointer; }
        button:disabled { opacity: .5; }
        .row { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
        .card { border: 1px solid #d8dbe0; border-radius: 8px; padding: 16px; margin-bottom: 16px; }
        .q { font-weight: 600; margin-bottom: 8px; }
        .meta { color: #59636e; font-size: 13px; margin-top: 8px; }
        .inference { color: #9a6700; }
        pre { background: #f6f8fa; padding: 8px; border-radius: 6px; overflow-x: auto; font-size: 13px; }
        details { margin-top: 8px; font-size: 13px; }
        .rate button { background: none; color: inherit; padding: 2px 8px; }
        .error { color: #cf222e; }
    </style>
</head>
<body>
<h1>Book Q&amp;A agent</h1>

@if ($books->isEmpty())
    <p>No books yet. Run <code>php artisan book:ingest books/your-book.pdf --title="..."</code> first.</p>
@else
<form id="ask">
    <div class="row">
        <select name="book">
            @foreach ($books as $book)
                <option value="{{ $book->id }}">{{ $book->title }}@if ($book->author) ({{ $book->author }})@endif</option>
            @endforeach
        </select>
        <label><input type="radio" name="mode" value="book" checked> Book only</label>
        <label><input type="radio" name="mode" value="beyond"> Beyond the book</label>
    </div>
    <textarea name="question" placeholder="Describe a habit or a person, or ask about the book" required></textarea>
    <button type="submit">Ask</button>
</form>
@endif

<div id="answers"></div>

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

form?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const data = new FormData(form);
    const button = form.querySelector('button');
    button.disabled = true;

    const card = el('div', { className: 'card' });
    card.append(el('div', { className: 'q' }, data.get('question')));
    card.append(el('div', { className: 'meta' }, 'Thinking...'));
    answers.prepend(card);

    try {
        const response = await fetch(`/books/${data.get('book')}/ask`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify({ question: data.get('question'), mode: data.get('mode') }),
        });
        const json = await response.json();
        card.lastChild.remove();

        if (!response.ok) {
            card.append(el('div', { className: 'error' }, json.error || json.message || 'Request failed'));
            return;
        }

        const a = json.answer;
        card.append(el('p', {}, a.answer));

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

        card.append(el('div', { className: 'meta' },
            `${json.model} · ${json.input_tokens} in / ${json.output_tokens} out tokens · ≈ ₹${json.cost_inr} · ${json.latency_ms} ms`));

        const rate = el('div', { className: 'rate meta' }, 'Was this right? ');
        [[1, 'Yes'], [-1, 'No']].forEach(([value, label]) => {
            const b = el('button', { type: 'button' }, label);
            b.onclick = async () => {
                await fetch(`/questions/${json.question_id}/rate`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                    body: JSON.stringify({ rating: value }),
                });
                rate.textContent = 'Saved.';
            };
            rate.append(b);
        });
        card.append(rate);
    } catch (error) {
        card.append(el('div', { className: 'error' }, String(error)));
    } finally {
        button.disabled = false;
    }
});
</script>
</body>
</html>
