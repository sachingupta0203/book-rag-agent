<?php

namespace Tests\Feature;

use App\Jobs\IngestBookJob;
use App\Models\Book;
use App\Models\EvalRun;
use App\Rag\BookAgent;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Every page and form, with fake drivers and a sync queue (see phpunit.xml).
 */
class WebUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->withoutMiddleware(ValidateCsrfToken::class);
        config(['rag.chunking.target_tokens' => 80, 'rag.chunking.overlap_tokens' => 20]);
    }

    private function sampleFile(string $name = 'garden.txt'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, file_get_contents(base_path('tests/Fixtures/sample-handbook.txt')));
    }

    private function uploadBook(): Book
    {
        $this->post('/books', ['file' => $this->sampleFile(), 'title' => 'Garden', 'author' => 'Tester', 'preset' => 'personality-colours'])
            ->assertRedirect();

        return Book::firstOrFail();
    }

    public function test_empty_states(): void
    {
        $this->get('/')->assertOk()->assertSee('No books yet');
        $this->get('/books')->assertOk()->assertSee('No books yet')->assertSee('Upload a book');
        $this->get('/costs')->assertOk()->assertSee('No questions asked yet');
        $this->get('/settings')->assertOk()->assertSee('fake driver is on');
    }

    public function test_preview_shows_chunks_and_cost_without_creating_a_book(): void
    {
        $response = $this->post('/books/preview', ['file' => $this->sampleFile(), 'title' => 'Garden'])
            ->assertOk()
            ->assertSee('Preview: Garden')
            ->assertSee('Chapter 1 The Kitchen Garden')
            ->assertSee('Looks right: ingest it');

        $this->assertSame(0, Book::count());

        // The confirm button posts the stored upload, not the file again.
        preg_match('#name="upload" value="([^"]+)"#', $response->getContent(), $m);
        $this->post('/books', ['upload' => $m[1], 'original_name' => 'garden.txt', 'title' => 'Garden'])->assertRedirect();

        $book = Book::firstOrFail();
        $this->assertSame('ready', $book->status);
        $this->assertSame('garden.txt', $book->source_file);
        $this->assertGreaterThan(2, $book->chunks()->count());
    }

    public function test_upload_ingests_and_book_page_works(): void
    {
        $book = $this->uploadBook();

        $this->assertSame('ready', $book->status);
        $this->assertStringContainsString('four colours', $book->instructions);
        $this->assertSame($book->chunks()->count(), $book->chunks_total);
        Storage::disk('local')->assertExists($book->file_path);

        $this->get('/books')->assertOk()->assertSee('Garden')->assertSee('ready');
        $this->get("/books/{$book->id}")->assertOk()->assertSee('Chunks')->assertSee('Pin');
        $this->get("/books/{$book->id}?find=aphids")->assertOk()->assertSee('Aphids')->assertDontSee('Tomatoes, peppers');
    }

    public function test_upload_is_queued_when_the_queue_is_async(): void
    {
        Queue::fake();

        $this->post('/books', ['file' => $this->sampleFile(), 'title' => 'Garden'])->assertRedirect();

        $book = Book::firstOrFail();
        $this->assertSame('queued', $book->status);
        Queue::assertPushed(IngestBookJob::class, fn ($job) => $job->bookId === $book->id);

        $this->get("/books/{$book->id}")->assertOk()->assertSee('Waiting for a worker')->assertSee('http-equiv="refresh"', false);
        $this->get('/')->assertSee('still being ingested');
        $this->postJson("/books/{$book->id}/ask", ['question' => 'Hi?', 'mode' => 'book'])->assertStatus(409);
    }

    public function test_upload_validation(): void
    {
        $this->post('/books', ['title' => 'No file'])->assertSessionHasErrors('file');
        $this->post('/books', ['file' => UploadedFile::fake()->create('book.docx', 10), 'title' => 'Word'])->assertSessionHasErrors('file');
        $this->post('/books', ['upload' => '../../.env', 'title' => 'Sneaky'])->assertSessionHasErrors('upload');
        $this->assertSame(0, Book::count());
    }

    public function test_unreadable_file_shows_an_error(): void
    {
        $this->from('/books')
            ->post('/books/preview', ['file' => UploadedFile::fake()->createWithContent('tiny.txt', 'too short'), 'title' => 'Tiny'])
            ->assertRedirect('/books')
            ->assertSessionHas('error');
    }

    public function test_failed_ingest_is_shown_on_the_book_page(): void
    {
        $book = Book::create(['title' => 'Broken', 'status' => 'failed', 'error' => 'OPENAI_API_KEY is not set.', 'source_file' => 'x.pdf', 'embedding_model' => 'x', 'chunk_tokens' => 600, 'chunk_overlap' => 100]);

        $this->get("/books/{$book->id}")->assertOk()->assertSee('Ingest failed')->assertSee('OPENAI_API_KEY is not set.');
    }

    public function test_pin_edit_reingest_and_delete(): void
    {
        $book = $this->uploadBook();
        $chunk = $book->chunks()->first();

        $this->post("/chunks/{$chunk->id}/pin")->assertRedirect();
        $this->assertTrue($chunk->fresh()->is_pinned);
        $this->get("/books/{$book->id}?pinned=1")->assertSee('pinned');

        $this->patch("/books/{$book->id}", ['title' => 'Garden v2', 'author' => '', 'instructions' => 'Be brief.'])->assertRedirect();
        $this->assertSame('Be brief.', $book->fresh()->instructions);

        $this->post("/books/{$book->id}/reingest")->assertRedirect();
        $this->assertSame('ready', $book->fresh()->status);
        $this->assertSame(0, $book->chunks()->where('is_pinned', true)->count()); // pins reset on re-ingest

        $path = $book->fresh()->file_path;
        $this->delete("/books/{$book->id}")->assertRedirect('/books');
        $this->assertSame(0, Book::count());
        Storage::disk('local')->assertMissing($path);
    }

    public function test_search_page(): void
    {
        $book = $this->uploadBook();

        $this->get("/books/{$book->id}/search")->assertOk()->assertSee('Search test');
        $this->get("/books/{$book->id}/search?q=slugs+after+rain&k=3")->assertOk()->assertSee('Slugs feed at night')->assertSee('Distance');
        $this->get("/books/{$book->id}/search?q=x&k=99")->assertSessionHasErrors('k');
    }

    public function test_ask_page_history_rating_and_costs(): void
    {
        $book = $this->uploadBook();

        $this->get("/?book={$book->id}")->assertOk()->assertSee('Beyond the book')->assertSee('Garden');

        $id = $this->postJson("/books/{$book->id}/ask", ['question' => 'What eats aphids?', 'mode' => 'beyond'])
            ->assertOk()
            ->json('question_id');

        $this->postJson("/questions/{$id}/rate", ['rating' => -1])->assertOk();

        $this->get("/books/{$book->id}/questions")->assertOk()->assertSee('What eats aphids?')->assertSee('rated wrong');
        $this->get("/books/{$book->id}/questions?rating=1")->assertOk()->assertDontSee('What eats aphids?');
        $this->get('/costs')->assertOk()->assertSee('Garden')->assertSee('fake');
    }

    public function test_eval_run(): void
    {
        $book = $this->uploadBook();

        $this->get("/books/{$book->id}/evals")->assertOk()->assertSee('fact-1'); // example set pre-filled

        $questions = json_encode([
            ['id' => 'q1', 'question' => 'What eats aphids?', 'mode' => 'book', 'expected_pages' => [3]],
            ['id' => 'q2', 'question' => 'What do birds eat?', 'mode' => 'beyond'],
        ]);

        $this->post("/books/{$book->id}/evals", ['name' => 'Smoke', 'questions' => $questions])->assertRedirect();

        $run = EvalRun::firstOrFail();
        $this->assertSame('done', $run->status);
        $this->assertSame(2, $run->total);
        $this->assertSame(2, $run->done);
        $this->assertTrue($run->results[0]['retrieval_hit']);

        $this->get("/evals/{$run->id}")->assertOk()->assertSee('Smoke')->assertSee('q1')->assertSee('right pages: yes');
        $this->get("/books/{$book->id}/evals")->assertSee('Smoke')->assertSee($questions === null ? '' : 'q2');
    }

    public function test_eval_validation(): void
    {
        $book = $this->uploadBook();
        Queue::fake();

        $this->post("/books/{$book->id}/evals", ['questions' => '{not json'])->assertSessionHas('error');
        $this->post("/books/{$book->id}/evals", ['questions' => '[{"question": "no id"}]'])->assertSessionHasErrors();
        $this->post("/books/{$book->id}/evals", ['questions' => '[{"id": "a", "question": "b", "mode": "other"}]'])->assertSessionHasErrors();

        Queue::assertNothingPushed();
    }

    public function test_settings_shows_config_but_never_keys(): void
    {
        config(['rag.chat.driver' => 'anthropic', 'rag.chat.anthropic.key' => 'sk-secret-value']);

        $this->get('/settings')
            ->assertOk()
            ->assertSee('claude-haiku-5-5')
            ->assertSee('set')
            ->assertDontSee('sk-secret-value')
            ->assertSee('pgvector');
    }

    public function test_agent_errors_are_returned_as_json(): void
    {
        $book = $this->uploadBook();
        config(['rag.chat.driver' => 'anthropic', 'rag.chat.anthropic.key' => null]);
        $this->app->forgetInstance(BookAgent::class);

        $this->postJson("/books/{$book->id}/ask", ['question' => 'Hi?', 'mode' => 'book'])
            ->assertStatus(502)
            ->assertJsonFragment(['error' => 'ANTHROPIC_API_KEY is not set. Add it to .env, or set RAG_CHAT_DRIVER=ollama or fake.']);
    }
}
