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

## Run it with Docker (recommended for your server)

Everything runs in containers; the server only needs Docker with the Compose plugin (and `make`).

```mermaid
flowchart LR
    B[Browser] -->|APP_PORT 8080| W[web<br/>nginx]
    W -->|FastCGI| A[app<br/>PHP-FPM + Laravel]
    A --> D[(db<br/>Postgres + pgvector)]
    K[worker<br/>queue:work] --> D
    A -. jobs table .-> K
    A & K --- S[(storage volume<br/>uploaded books, logs)]
    A & K -. optional .-> O[ollama<br/>free local models]
    A & K -. HTTPS .-> C[Claude / OpenAI APIs]
```

```bash
git clone https://github.com/sachingupta0203/book-rag-agent.git
cd book-rag-agent
make setup        # creates .env, generates APP_KEY, builds images, starts everything
```

Open `http://<server-ip>:8080`. It starts on the free fake drivers; upload `tests/Fixtures/sample-handbook.txt` from the Books page to try the flow.

| Service | What it does |
| --- | --- |
| `web` | nginx; the only port exposed (`APP_PORT`, default 8080), 64 MB uploads |
| `app` | PHP-FPM + Laravel; runs migrations when it starts |
| `worker` | Runs ingest and eval jobs in the background |
| `db` | Postgres 16 + pgvector; also on `127.0.0.1:5433` of the server for a DB client |
| `ollama` | Optional free local models (`make ollama-up`) |

Data lives in Docker volumes (`pgdata`, `storage`, `ollama`), so it survives `make down` and rebuilds. `docker compose down -v` deletes it.

**Everyday commands** (`make help` lists all):

| Command | Does |
| --- | --- |
| `make up` | Start, rebuilding if the code changed (after `git pull`) |
| `make restart` | Apply `.env` changes (new keys, models, chunk size) |
| `make logs` | Follow logs from all services |
| `make ps` | Service status |
| `make artisan c="book:list"` | Run any command, e.g. `c="book:ask 1 'What eats aphids?' --show-prompt"` |
| `make test` | Run the test suite inside Docker |
| `make down` | Stop everything (data is kept) |

**Switch to real models:** put your keys in `.env`, set `RAG_EMBEDDINGS_DRIVER=openai` and `RAG_CHAT_DRIVER=anthropic`, then `make restart`. If you change the embedding model or `RAG_EMBEDDING_DIMENSIONS`, run `make fresh` (this deletes stored books) and upload again.

**Free local models in Docker:** `make ollama-up`, `make ollama-pull`, then in `.env` set both drivers to `ollama`, `OLLAMA_URL=http://ollama:11434`, `RAG_EMBEDDING_DIMENSIONS=768`, and run `make restart` and `make fresh`. An 8B model needs about 8 GB of free RAM and is slow without a GPU. Ollama already installed on the server? Use `OLLAMA_URL=http://host.docker.internal:11434` instead.

**On a shared network:** the app has no accounts. Set `APP_BASIC_AUTH_USER` and `APP_BASIC_AUTH_PASSWORD` in `.env` (then `make restart`) to put one password in front of the whole site. For a server reachable from the internet, also put it behind HTTPS or a VPN, and set `APP_ENV=production` and `APP_DEBUG=false`.

**Troubleshooting**
- `make ps` shows `app` restarting: `make logs`. "APP_KEY is empty" means run `make key`; "Could not reach Postgres" means check the `db` service.
- A book stays "queued": the `worker` service isn't running (`make ps`, `make logs`).
- Port 8080 or 5433 already used: change `APP_PORT` or `DB_HOST_PORT` in `.env`, then `make up`.

## Run it without Docker (for development)

Needs PHP 8.3+ with `pdo_pgsql`, Composer, and `pdftotext` (`apt install poppler-utils` / `brew install poppler`). The database still runs in Docker.

```bash
composer install
cp .env.example .env            # starts with fake drivers: no API keys, no cost
php artisan key:generate
docker compose up -d db         # Postgres 16 + pgvector on 127.0.0.1:5433
php artisan migrate
composer serve                  # terminal 1: web app on http://127.0.0.1:8000 (64 MB uploads)
composer worker                 # terminal 2: runs ingest and eval jobs in the background
```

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

Ingesting and evals run as queued jobs (the `worker` service, or `composer worker` without Docker). Pages refresh by themselves while a job runs.

Uploads: Docker and `composer serve` allow 64 MB. Plain `php artisan serve` uses PHP's default (often 2 MB), and the app tells you when a file is too big.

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
   php artisan migrate:fresh        # Docker: make fresh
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
| `Dockerfile`, `docker-compose.yml`, `docker/`, `Makefile` | Docker images, services, nginx/PHP config, shortcuts |
| `prompts/personality-colours.md` | Book-specific instructions for the colour book |
| `eval/questions.example.json` | Starter test set |

## Tests

```bash
make test            # inside Docker
php artisan test     # without Docker: needs the db service running (uses book_rag_test)
```

Tests use the fake drivers and `Http::fake()`, so they never call a paid API.

See **[LEARNING.md](LEARNING.md)** for what to watch for at each step and experiments to try.
