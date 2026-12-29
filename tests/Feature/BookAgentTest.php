<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Question;
use App\Rag\BookAgent;
use App\Rag\Ingestor;
use App\Rag\PromptBuilder;
use App\Rag\Retriever;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Runs the whole pipeline against a real Postgres + pgvector database,
 * with the fake embedding and chat drivers (see phpunit.xml), so no API calls.
 */
class BookAgentTest extends TestCase
{
    use RefreshDatabase;

    private function ingest(): Book
    {
        config(['rag.chunking.target_tokens' => 80, 'rag.chunking.overlap_tokens' => 20]);
        $this->app->forgetInstance(Ingestor::class);

        return app(Ingestor::class)->ingest(base_path('tests/Fixtures/sample-handbook.txt'), 'Sample handbook', 'Test Author');
    }

    public function test_ingest_stores_chunks_with_vectors(): void
    {
        $book = $this->ingest();

        $this->assertSame('fake-hash', $book->embedding_model);
        $this->assertGreaterThan(2, $book->chunks()->count());
        $this->assertSame(0, $book->chunks()->whereNull('page_start')->count());

        $dims = \DB::selectOne('SELECT vector_dims(embedding) AS d FROM chunks LIMIT 1')->d;
        $this->assertSame(1536, (int) $dims);
    }

    public function test_retrieval_finds_the_relevant_page_first(): void
    {
        $book = $this->ingest();

        $rows = app(Retriever::class)->retrieve($book, 'slugs at night after rain', 3, withPinned: false);

        $this->assertSame(4, $rows[0]->page_start);
        $this->assertStringContainsString('Slugs', $rows[0]->content);
        $this->assertLessThanOrEqual($rows[1]->distance, $rows[0]->distance);
    }

    public function test_pinned_chunks_are_always_included_first(): void
    {
        $book = $this->ingest();
        $pinned = $book->chunks()->orderBy('chunk_index')->first();
        $pinned->update(['is_pinned' => true]);

        $rows = app(Retriever::class)->retrieve($book, 'slugs at night after rain');

        $this->assertSame($pinned->id, $rows[0]->id);
        $this->assertNull($rows[0]->distance);
        $this->assertCount(count(array_unique(array_column($rows, 'id'))), $rows);
    }

    public function test_prompt_numbers_excerpts_and_sets_mode_rules(): void
    {
        $book = $this->ingest();
        $rows = app(Retriever::class)->retrieve($book, 'watering', 2, withPinned: false);

        $book = app(PromptBuilder::class)->build($book, 'When should I water?', 'book', $rows);
        $beyond = app(PromptBuilder::class)->build(Book::first(), 'When should I water?', 'beyond', $rows);

        $this->assertStringContainsString('Mode: BOOK ONLY', $book['system']);
        $this->assertStringContainsString('Mode: BEYOND THE BOOK', $beyond['system']);
        $this->assertMatchesRegularExpression('/^\[1\] \(Chapter 1.*p+\. ?\d/m', $book['user']);
        $this->assertStringContainsString('Question: When should I water?', $book['user']);
    }

    public function test_ask_answers_and_logs_the_question(): void
    {
        $book = $this->ingest();

        $result = app(BookAgent::class)->ask($book, 'How often should I water?', 'book', 'cli');

        $this->assertTrue($result['answer']['covered']);
        $this->assertNotEmpty($result['answer']['evidence']);
        $this->assertSame('fake', $result['model']);

        $log = Question::find($result['question_id']);
        $this->assertSame('book', $log->mode);
        $this->assertSame('cli', $log->source);
        $this->assertNotEmpty($log->retrieved);
        $this->assertGreaterThan(0, $log->input_tokens);
    }

    public function test_http_endpoint_validates_and_answers(): void
    {
        $book = $this->ingest();

        $this->withoutMiddleware(ValidateCsrfToken::class);

        $this->postJson("/books/{$book->id}/ask", ['question' => 'x', 'mode' => 'wrong'])
            ->assertStatus(422);

        $this->postJson("/books/{$book->id}/ask", ['question' => 'What do birds eat?', 'mode' => 'beyond'])
            ->assertOk()
            ->assertJsonStructure(['question_id', 'answer' => ['answer', 'evidence', 'inference'], 'retrieved', 'cost_inr'])
            ->assertJsonMissingPath('prompt');

        $this->get('/')->assertOk()->assertSee('Sample handbook');
    }

    public function test_cli_commands_run(): void
    {
        $this->artisan('book:ingest', ['path' => 'tests/Fixtures/sample-handbook.txt', '--title' => 'Garden', '--dry-run' => true])
            ->assertSuccessful();

        $this->artisan('book:ingest', ['path' => 'tests/Fixtures/sample-handbook.txt', '--title' => 'Garden'])
            ->assertSuccessful();

        $this->artisan('book:search', ['book' => 'Garden', 'query' => 'aphids'])->assertSuccessful();
        $this->artisan('book:ask', ['book' => 'Garden', 'question' => 'What eats aphids?', '--show-prompt' => true])->assertSuccessful();
        $this->artisan('book:list')->assertSuccessful();
        $this->artisan('book:costs')->assertSuccessful();
    }
}
