# Learning guide

The point of this project is to understand each moving part of RAG, not just to get answers.
Go step by step: run one command, look at what it produced, then read the code behind it.

```mermaid
flowchart LR
    S1[1 Extract] --> S2[2 Chunk] --> S3[3 Embed + store] --> S4[4 Retrieve] --> S5[5 Answer] --> S6[6 Beyond mode] --> S7[7 Evaluate] --> S8[8 Upgrades]
```

## Using the web UI to learn

- **Preview before ingesting:** on the Books page, "Preview chunks and cost first" shows exactly how the book was split. Fix junk here, before paying for embeddings.
- **Search test before Ask:** check that the right pages come back for a question before blaming the model.
- **Rate answers:** "No" ratings are your to-do list; filter them in Question history and turn them into eval questions.
- **Queues:** uploads and evals return at once and a worker does the work. Stop the worker, upload a book, and watch it wait in "queued": that is how background jobs behave.

## What the Docker setup teaches

- **One image, two jobs:** `app` and `worker` run the same image with different commands. Read `docker-compose.yml` to see how.
- **Volumes:** books and the database live in named volumes, so rebuilding containers doesn't lose data. `docker compose down -v` does.
- **Config through the environment:** `.env` feeds the containers; Docker overrides `DB_HOST=db` because inside the network the database is reached by its service name.
- **Healthchecks and start order:** the worker waits until `app` has migrated; `app` waits until Postgres is healthy.
- **Why `DB_QUEUE_RETRY_AFTER=3700`:** a queue hands a job to another worker if it hasn't finished within that time. The default 90 s would start a second copy of a long ingest.

## Before you spend anything

- **Run everything on the fake drivers first.** You can learn steps 1, 2, 4 (mechanics), 5 (prompt shape) and 7 for free.
- **API keys live only in `.env`.** `.env` is git-ignored. Never paste a key into code, a commit, a screenshot or a chat. If one leaks, revoke it in the provider console straight away.
- **Set a spending limit** in both the Claude Console and the OpenAI dashboard before your first real call.
- **Check cost before ingesting:** `book:ingest ... --dry-run` prints the token count and an estimate.
- **Watch `book:costs`.** Every question logs its tokens and an estimated ₹ cost. The prices in `.env` are only for this estimate; the provider dashboard is the truth.
- **Expected spend for one book:** embedding ≈ ₹0.20 per ingest; Claude Haiku ≈ ₹0.06 per question, Sonnet ≈ ₹1.20 (Dec 2026 prices, $1 = ₹95).

## Step by step: what to notice

### 1. Extract (`TextExtractor`)
- Open the extracted text of a few pages (`book:ingest --dry-run`). Headers, footers and page numbers leak into the text; every bit of junk ends up in your chunks.
- Scanned PDFs have no text layer. If extraction returns almost nothing, run OCR first (`ocrmypdf`).
- Page numbers in the PDF file are not always the printed page numbers. Citations use PDF page order.

### 2. Chunk (`Chunker`)
- Chunk size is the biggest single knob. Too small: an idea is split and loses context. Too big: one chunk covers several topics and its vector becomes "blurry".
- Overlap exists so an idea on a boundary is whole in at least one chunk. It also costs extra tokens.
- Token counts here are estimated (characters / 4). Real tokenizers differ, and Claude's newer models count about 30% more tokens for the same text.
- **Try:** `RAG_CHUNK_TOKENS=300`, `600`, `1000`; re-ingest each and compare `book:eval` scores.

### 3. Embed and store (`Embeddings/*`, `Ingestor`, chunks migration)
- An embedding is a list of numbers (1536 for `text-embedding-3-small`) that places text in "meaning space".
- The question and the chunks **must use the same model**. Vectors from different models are not comparable, and the column size is fixed by the migration.
- Embedding is batched (`RAG_EMBEDDING_BATCH`) because one API call per chunk is slow and hits rate limits.
- The HNSW index makes search fast on large tables. For one book a full scan is fine; for many books the index matters.
- **Try:** ingest the same book with `fake`, then with `openai`. Ask "angry customer" when the book says "furious client". Fake fails, the real model finds it. That gap is what embeddings are for.

### 4. Retrieve (`Retriever`)
- `embedding <=> query` is cosine distance: 0 = same meaning, around 1 = unrelated.
- **Always read what was retrieved** (`book:search`) before blaming the model. Most bad answers are retrieval failures: the right page was never sent.
- `top_k` trades recall against cost and noise. More chunks = more chance the answer is in there, but more tokens and more distraction.
- `RAG_MAX_DISTANCE` drops weak matches; useful for "the book doesn't cover this".
- Pinned chunks fix a common problem: a question like "is this person Blue?" may not retrieve the page that defines all four colours.
- **Try:** `RAG_TOP_K=3` vs `8`; and search with the behaviour description vs the word "Blue".

### 5. Answer (`PromptBuilder`, `Chat/*`, `AnswerParser`)
- Run `book:ask ... --show-prompt` and read the whole prompt. That is everything the model knows: no hidden memory of the book.
- Grounding rules ("only use the excerpts", "say if not covered") are what stop invented answers. Remove one and watch the eval results change.
- Models sometimes break the JSON format. `AnswerParser` handles fences and extra text; check `parse_error` in the logs.
- `max_tokens` caps the reply length (and cost). If answers end with `[truncated]`, raise `RAG_MAX_TOKENS`.
- Input tokens dominate the bill: 5 chunks × 600 tokens is most of every request.
- **Try:** Haiku vs Sonnet on the same 20 questions: compare quality against ₹ in `book:costs`.

### 6. Beyond the book
- The model's general knowledge is useful but unlabelled; the `inference` list keeps your source and the model's opinion apart.
- In book mode, `inference` should always be empty. `book:eval` checks this.
- The colour framework is a simplification and is not backed by mainstream personality research. A label from a few behaviours is a guess; treat it as a conversation prompt, not a fact about a person. Don't store real customers' names next to labels.

### 7. Evaluate (`book:eval`)
- Write the questions **before** tuning, and fill `expected_pages` from your own copy so retrieval is scored, not just the answer.
- Change one setting at a time and re-run. Results are saved to `storage/app/private/eval/` with the settings used, so you can compare runs.
- The automatic checks only test structure (cited? said "not covered"? valid JSON?). Read the answers yourself; a pass can still be wrong.
- Model output varies between runs. A one-question difference is noise.

### 8. Upgrades to try next
- **Hybrid search:** combine Postgres full-text search (`tsvector`) with vector search; helps with exact names and terms.
- **Reranking:** retrieve 20, let a model pick the best 5.
- **Prompt caching:** pinned chunks and the system prompt repeat on every call; Claude's prompt caching makes repeated input much cheaper.
- **Horizon:** ingest and evals already run as queued jobs (`app/Jobs`); switch the queue to Redis and run them on Horizon to watch them in its dashboard.
- **Chat memory:** send the last few turns so follow-up questions work.
- **Many books:** everything is already keyed by `book_id`; add a book picker per question or search across books.
- **Streaming:** stream the answer to the page instead of waiting for the full reply.

## Concepts in one line each

| Term | Meaning |
| --- | --- |
| Token | A piece of a word; APIs bill per million tokens, input and output priced separately |
| Embedding | Numbers that represent the meaning of a text |
| Vector store | A database that finds the nearest embeddings fast (pgvector here) |
| Cosine distance | How different two vectors' directions are; lower = more similar |
| Chunk | A passage of the book stored and searched as one unit |
| Retrieval | Finding the chunks most related to the question |
| Grounding | Making the model answer from given text instead of memory |
| Hallucination | A confident answer not supported by the source |
| Context window | How many tokens the model can read in one request |
| Eval set | Fixed questions used to measure changes |

## Copyright

Use a copy you own, keep the book and its chunks private (the `books/` folder is git-ignored and the database stays local), and don't put the agent online for other people. The excerpts are sent to the API providers when you ask questions, so read their data policies.
