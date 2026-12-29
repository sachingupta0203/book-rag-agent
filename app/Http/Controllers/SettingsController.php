<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Throwable;

/** Read-only view of what the app is running with. Settings are changed in .env. */
class SettingsController extends Controller
{
    public function __invoke(): View
    {
        $rag = config('rag');
        $warnings = [];

        if ($rag['embeddings']['driver'] === 'openai' && blank($rag['embeddings']['openai']['key'])) {
            $warnings[] = 'RAG_EMBEDDINGS_DRIVER is openai but OPENAI_API_KEY is empty.';
        }
        if ($rag['chat']['driver'] === 'anthropic' && blank($rag['chat']['anthropic']['key'])) {
            $warnings[] = 'RAG_CHAT_DRIVER is anthropic but ANTHROPIC_API_KEY is empty.';
        }
        if ($rag['embeddings']['driver'] === 'fake' || $rag['chat']['driver'] === 'fake') {
            $warnings[] = 'A fake driver is on: answers are placeholders. Good for learning the flow, not for real answers.';
        }

        $vectorDims = null;
        $pgvector = null;
        try {
            $pgvector = DB::selectOne("SELECT extversion FROM pg_extension WHERE extname = 'vector'")?->extversion;
            $vectorDims = DB::selectOne("SELECT atttypmod AS dims FROM pg_attribute WHERE attrelid = 'chunks'::regclass AND attname = 'embedding'")?->dims;
        } catch (Throwable) {
            $warnings[] = 'Could not read the database. Is Postgres running and migrated?';
        }

        if ($vectorDims && (int) $vectorDims !== (int) $rag['embeddings']['dimensions']) {
            $warnings[] = "The chunks table stores {$vectorDims}-dimension vectors but RAG_EMBEDDING_DIMENSIONS is {$rag['embeddings']['dimensions']}. Run php artisan migrate:fresh (this deletes your books).";
        }

        $queue = config('queue.default');

        return view('settings', [
            'rag' => $rag,
            'warnings' => $warnings,
            'pgvector' => $pgvector,
            'vectorDims' => $vectorDims,
            'queue' => $queue,
            'pendingJobs' => $queue === 'database' && Schema::hasTable('jobs') ? DB::table('jobs')->count() : null,
            'failedJobs' => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : null,
            'uploadLimit' => ini_get('upload_max_filesize').' per file, '.ini_get('post_max_size').' per request',
        ]);
    }
}
