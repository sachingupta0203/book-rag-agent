<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // pgvector adds the `vector` column type and the <=> (cosine distance) operator.
        DB::statement('CREATE EXTENSION IF NOT EXISTS vector');

        Schema::create('chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained()->cascadeOnDelete();
            $table->string('chapter')->nullable();
            $table->unsignedInteger('page_start');
            $table->unsignedInteger('page_end');
            $table->unsignedInteger('chunk_index');
            $table->text('content');
            $table->unsignedInteger('token_count');
            // Pinned chunks are always sent to the model (e.g. the book's summary of its framework).
            $table->boolean('is_pinned')->default(false);
            $table->timestamps();

            $table->index(['book_id', 'chunk_index']);
        });

        $dimensions = (int) config('rag.embeddings.dimensions');

        // Plain SQL on purpose: this is the part of the project worth seeing un-abstracted.
        DB::statement("ALTER TABLE chunks ADD COLUMN embedding vector({$dimensions}) NOT NULL");

        // HNSW = an approximate nearest-neighbour index. Without it Postgres compares the
        // question against every chunk (fine for one book, slow for thousands).
        DB::statement('CREATE INDEX chunks_embedding_hnsw ON chunks USING hnsw (embedding vector_cosine_ops)');
    }

    public function down(): void
    {
        Schema::dropIfExists('chunks');
    }
};
