<?php

namespace App\Http\Controllers;

use App\Jobs\IngestBookJob;
use App\Models\Book;
use App\Rag\Chunker;
use App\Rag\Contracts\EmbeddingClient;
use App\Rag\Cost;
use App\Rag\TextExtractor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class BookController extends Controller
{
    /** Uploaded books live on the private local disk: storage/app/private/uploads */
    private const UPLOAD_DIR = 'uploads';

    public function index(): View
    {
        $books = Book::withCount(['chunks', 'questions', 'chunks as pinned_count' => fn ($q) => $q->where('is_pinned', true)])
            ->latest()
            ->get();

        return view('books.index', [
            'books' => $books,
            'presets' => $this->presets(),
            'uploadLimit' => $this->uploadLimit(),
            'autoRefresh' => $books->contains(fn (Book $b) => $b->isBusy()) ? 3 : null,
        ]);
    }

    /** Step 1-2 only: extract and chunk, show the result and the estimated cost. No API calls. */
    public function preview(Request $request, TextExtractor $extractor, Chunker $chunker): View|RedirectResponse
    {
        $data = $this->validateUpload($request);
        $upload = $this->storeUpload($request, $data);

        try {
            $pages = $extractor->pages(Storage::disk('local')->path($upload));
            $chunks = $chunker->chunk($pages);
        } catch (Throwable $e) {
            Storage::disk('local')->delete($upload);

            return back()->withInput()->with('error', 'Could not read this file: '.$e->getMessage());
        }

        $tokens = array_sum(array_column($chunks, 'token_count'));

        return view('books.preview', [
            'data' => $data,
            'upload' => $upload,
            'originalName' => $request->file('file')?->getClientOriginalName() ?? basename($upload),
            'pages' => count($pages),
            'emptyPages' => count(array_filter($pages, fn ($p) => trim($p) === '')),
            'chunks' => $chunks,
            'tokens' => $tokens,
            'embeddingCost' => Cost::embeddingInr($tokens),
            'embeddingModel' => app(EmbeddingClient::class)->model(),
        ]);
    }

    /** Creates the book and queues steps 1-3 (extract, chunk, embed + store). */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateUpload($request);
        $upload = $this->storeUpload($request, $data);

        $book = Book::create([
            'title' => $data['title'],
            'author' => $data['author'] ?? null,
            'status' => Book::QUEUED,
            'source_file' => $request->file('file')?->getClientOriginalName() ?? ($data['original_name'] ?? basename($upload)),
            'file_path' => $upload,
            'instructions' => $this->instructions($data),
            'embedding_model' => app(EmbeddingClient::class)->model(),
            'chunk_tokens' => (int) config('rag.chunking.target_tokens'),
            'chunk_overlap' => (int) config('rag.chunking.overlap_tokens'),
        ]);

        IngestBookJob::dispatch($book->id);

        return redirect()->route('books.show', $book)->with('ok', "\"{$book->title}\" is being ingested.");
    }

    public function show(Request $request, Book $book): View
    {
        $chunks = $book->chunks()
            ->when($request->filled('find'), fn ($q) => $q->where('content', 'ilike', '%'.$request->string('find').'%'))
            ->when($request->boolean('pinned'), fn ($q) => $q->where('is_pinned', true))
            ->orderBy('chunk_index')
            ->paginate(20)
            ->withQueryString();

        return view('books.show', [
            'book' => $book,
            'chunks' => $chunks,
            'pinnedCount' => $book->chunks()->where('is_pinned', true)->count(),
            'questionCount' => $book->questions()->count(),
            'spent' => (float) $book->questions()->sum('cost_inr'),
            'presets' => $this->presets(),
            'autoRefresh' => $book->isBusy() ? 3 : null,
        ]);
    }

    public function update(Request $request, Book $book): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'author' => ['nullable', 'string', 'max:255'],
            'instructions' => ['nullable', 'string', 'max:10000'],
        ]);

        $book->update($data);

        return back()->with('ok', 'Saved. The new instructions apply to the next question.');
    }

    /** Rebuild chunks with the current settings (e.g. after changing RAG_CHUNK_TOKENS). */
    public function reingest(Book $book): RedirectResponse
    {
        if (! $book->file_path || ! Storage::disk('local')->exists($book->file_path)) {
            return back()->with('error', 'The original file is not stored (books added from the command line). Re-run book:ingest --fresh instead.');
        }

        if ($book->isBusy()) {
            return back()->with('error', 'This book is already being ingested.');
        }

        $book->update(['status' => Book::QUEUED, 'error' => null, 'chunks_done' => 0]);
        IngestBookJob::dispatch($book->id);

        return back()->with('ok', 'Re-ingest queued with the current chunk and embedding settings. Pins will be reset.');
    }

    public function destroy(Book $book): RedirectResponse
    {
        if ($book->file_path) {
            Storage::disk('local')->delete($book->file_path);
        }

        $title = $book->title;
        $book->delete(); // chunks, questions and eval runs go with it (cascade)

        return redirect()->route('books.index')->with('ok', "Deleted \"{$title}\" and everything stored for it.");
    }

    private function validateUpload(Request $request): array
    {
        return $request->validate([
            'file' => ['required_without:upload', 'nullable', 'file', 'extensions:pdf,txt,md', 'max:'.(50 * 1024)],
            // After a preview the file is already stored; the form sends its stored name back.
            'upload' => ['required_without:file', 'nullable', 'string', 'regex:#^'.self::UPLOAD_DIR.'/[0-9a-f-]{36}\.(pdf|txt|md)$#'],
            'original_name' => ['nullable', 'string', 'max:255'],
            'title' => ['required', 'string', 'max:255'],
            'author' => ['nullable', 'string', 'max:255'],
            'preset' => ['nullable', 'string', Rule::in(array_keys($this->presets()))],
            'instructions' => ['nullable', 'string', 'max:10000'],
        ], [
            'file.required_without' => 'Choose a PDF, .txt or .md file.',
            'file.extensions' => 'Only PDF, .txt and .md files are supported.',
            'file.max' => 'The file is larger than 50 MB.',
            'file.uploaded' => 'The upload failed, usually because the file is larger than PHP allows ('.$this->uploadLimit().'). See the README for how to raise the limit.',
        ]);
    }

    private function storeUpload(Request $request, array $data): string
    {
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $extension = strtolower($file->getClientOriginalExtension());

            return $file->storeAs(self::UPLOAD_DIR, Str::uuid().'.'.$extension, 'local');
        }

        abort_unless(Storage::disk('local')->exists($data['upload']), 422, 'The previewed file has expired. Upload it again.');

        return $data['upload'];
    }

    private function instructions(array $data): ?string
    {
        if (filled($data['instructions'] ?? null)) {
            return $data['instructions'];
        }

        if (filled($data['preset'] ?? null)) {
            return $this->presets()[$data['preset']];
        }

        return null;
    }

    /** Book-specific prompt files in prompts/, keyed by file name. */
    private function presets(): array
    {
        return collect(File::glob(base_path('prompts/*.md')))
            ->mapWithKeys(fn ($path) => [basename($path, '.md') => File::get($path)])
            ->all();
    }

    private function uploadLimit(): string
    {
        return ini_get('upload_max_filesize').' per file, '.ini_get('post_max_size').' per request';
    }
}
