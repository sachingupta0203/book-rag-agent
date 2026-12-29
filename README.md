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

php artisan book:ingest tests/Fixtures/sample-handbook.txt --title="Sample handbook"
php artisan book:search 1 "slugs after rain"
php artisan book:ask 1 "What eats aphids?" --show-prompt
php artisan serve               # open http://localhost:8000
```

The fake drivers let you run every step without spending anything. The fake embeddings only match shared words (not meaning) and the fake model just points at excerpt 1, so answers are placeholders.

## Use your own book with real models

1. Put the PDF in `books/` (git-ignored; never commit a book).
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
| `prompts/personality-colours.md` | Book-specific instructions for the colour book |
| `eval/questions.example.json` | Starter test set |

## Tests

```bash
php artisan test     # needs the Docker database running (uses book_rag_test)
```

Tests use the fake drivers and `Http::fake()`, so they never call a paid API.

See **[LEARNING.md](LEARNING.md)** for what to watch for at each step and experiments to try.
