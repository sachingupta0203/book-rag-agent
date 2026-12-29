# Book Q&A agent

Ask questions about a book you own and get answers grounded in its pages, with citations.
A learning project for RAG (retrieval-augmented generation) in Laravel + Postgres/pgvector + Claude.

```mermaid
flowchart LR
    subgraph Once per book: php artisan book:ingest
        A[Book PDF] --> B[Extract text<br/>keep page numbers] --> C[Chunk<br/>~600 tokens] --> D[Embed<br/>1536-dim vectors] --> E[(pgvector<br/>chunks table)]
    end
    subgraph Every question: web page or book:ask
        Q[Question] --> QE[Embed question] --> R[Retrieve top 5<br/>+ pinned chunks]
        E -. cosine distance .-> R
        R --> P[Build prompt<br/>book or beyond mode] --> L[Claude] --> J[JSON answer<br/>pages, inference, details] --> LOG[(questions log<br/>tokens, ₹, rating)]
    end
```

Two modes:
- **Book only:** answers strictly from the retrieved excerpts, or says the book doesn't cover it.
- **Beyond the book:** applies the book's framework to new situations; the model's own reasoning is listed separately as `inference`.

## Quick start (free, offline)

Needs PHP 8.3+, Composer, Docker, and `pdftotext` (`apt install poppler-utils` / `brew install poppler`).

```bash
composer install
cp .env.example .env            # starts with fake drivers: no API keys, no cost
php artisan key:generate
docker compose up -d            # Postgres 16 + pgvector on port 5433
php artisan migrate

composer serve                  # terminal 1: web app on http://127.0.0.1:8000 (64 MB uploads)
composer worker                 # terminal 2: runs ingest and eval jobs in the background
```

Then open http://127.0.0.1:8000, go to **Books** and upload `tests/Fixtures/sample-handbook.txt` to try the flow.

The fake drivers let you run every step without spending anything. The fake embeddings only match shared words (not meaning) and the fake model just points at excerpt 1, so answers are placeholders.

## Web UI

Everything the commands do is also in the browser:

| Page | What you can do |
| --- | --- |
| **Ask** | Pick a book, choose "Book only" or "Beyond the book", get a cited answer with retrieved chunks, tokens and cost; rate it right/wrong |
| **Books** | Upload a PDF/.txt/.md with title, author and book-specific instructions; **Preview** shows pages, chunks, tokens and embedding cost before any API call |
| **Book › Overview & chunks** | Ingest progress, errors, stats; browse/filter chunks, pin/unpin; edit title, author, instructions; re-ingest with new settings; delete |
| **Book › Search test** | Retrieval only: nearest chunks with cosine distance, no LLM cost |
| **Book › Question history** | Every question with answer, evidence, inference, raw reply, tokens, cost; filter by source and rating |
| **Book › Evals** | Paste or edit a JSON question set, run it in the background, compare runs (score, settings, cost) |
| **Costs** | Estimated spend by book, model and source, plus embedding cost |
| **Settings** | Current drivers, models, chunking, retrieval, pgvector version, queue and upload limits, with warnings for missing keys or a dimension mismatch (keys are never shown) |

Ingesting and evals run as queued jobs, so keep `composer worker` running. Pages refresh by themselves while a job runs.
Prefer no worker? Set `QUEUE_CONNECTION=sync` in `.env` and they run during the request instead.

Uploads: `composer serve` allows 64 MB. Plain `php artisan serve` uses PHP's default (often 2 MB), and the app tells you when a file is too big.

There is no login: it's a local learning app. Don't put it on the internet as it is.

## Use your own book with real models

Upload it on the **Books** page, or use the commands below. Uploaded files are stored in `storage/app/private/uploads` (git-ignored).

1. For the command line, put the PDF in `books/` (git-ignored; never commit a book).
2. Buy API credit (Claude has a $5 minimum; OpenAI is prepaid too) and put the keys in `.env`:
   ```
   RAG_EMBEDDINGS_DRIVER=openai
   RAG_CHAT_DRIVER=anthropic
   OPENAI_API_KEY=...
   ANTHROPIC_API_KEY=...
   ```
3. Re-create the tables if you ingested with other settings, then ingest:
   ```bash
   php artisan migrate:fresh
   php artisan book:ingest books/your-book.pdf --title="Your book" --author="..." --dry-run   # check chunks and cost first
   php artisan book:ingest books/your-book.pdf --title="Your book" --author="..." --instructions=prompts/personality-colours.md
   ```
4. Pin the chunk(s) that summarise the book's framework so every answer sees them:
   ```bash
   php artisan book:chunks 1 --find="four colours"
   php artisan book:pin 1 <chunk ids>
   ```
5. Copy `eval/questions.example.json`, fill in `expected_pages` from your copy, and run `php artisan book:eval 1 eval/my-questions.json`.

Free alternative: install [Ollama](https://ollama.com), `ollama pull nomic-embed-text` and `ollama pull llama3.1:8b`, set both drivers to `ollama` and `RAG_EMBEDDING_DIMENSIONS=768`, then `migrate:fresh`.

## Commands

| Command | What it does | Learning step |
| --- | --- | --- |
| `book:ingest {path} --dry-run` | Extract + chunk only, show stats and estimated cost | 1-2 |
| `book:ingest {path} --title= --instructions=` | Extract, chunk, embed, store | 1-3 |
| `book:chunks {book} --find=` | Browse chunks | 2 |
| `book:pin {book} {ids*}` | Always send these chunks | 5 |
| `book:search {book} {query}` | Retrieval only, with distances | 4 |
| `book:ask {book} {question} --mode=beyond --show-prompt` | Full answer, prints the exact prompt | 5-6 |
| `book:eval {book} {file}` | Score a question set, save results to `storage/app/private/eval/` | 7 |
| `book:costs` | Estimated spend from logged tokens | all |
| `book:list` | Books, chunk counts, settings | all |

`{book}` is the ID or part of the title.

## Where things live

| Path | What |
| --- | --- |
| `config/rag.php` | Every setting worth experimenting with |
| `app/Rag/TextExtractor.php` | PDF/text to pages |
| `app/Rag/Chunker.php` | Pages to overlapping chunks |
| `app/Rag/Embeddings/*` | OpenAI, Ollama, fake |
| `app/Rag/Ingestor.php` | Embed + store with raw pgvector SQL |
| `app/Rag/Retriever.php` | The `<=>` similarity query |
| `app/Rag/PromptBuilder.php` | System prompt, modes, numbered excerpts |
| `app/Rag/Chat/*` | Claude (plain HTTP), Ollama, fake |
| `app/Rag/AnswerParser.php` | Defensive JSON parsing |
| `app/Rag/BookAgent.php` | The question flow end to end |
| `app/Rag/Evaluator.php` | Scores a question set (used by `book:eval` and the Evals page) |
| `app/Jobs/*` | Queued ingest and eval jobs |
| `app/Http/Controllers/*`, `resources/views/*` | The web UI (Blade, no build step) |
| `prompts/personality-colours.md` | Book-specific instructions for the colour book |
| `eval/questions.example.json` | Starter test set |

## Tests

```bash
php artisan test     # needs the Docker database running (uses book_rag_test)
```

Tests use the fake drivers and `Http::fake()`, so they never call a paid API.

See **[LEARNING.md](LEARNING.md)** for what to watch for at each step and experiments to try.
