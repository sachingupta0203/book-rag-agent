<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('books', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('author')->nullable();
            $table->string('source_file');
            // Extra instructions for this book (for example prompts/personality-colours.md).
            $table->text('instructions')->nullable();
            // Recorded so you can compare runs after changing models or chunk size.
            $table->string('embedding_model');
            $table->unsignedInteger('chunk_tokens');
            $table->unsignedInteger('chunk_overlap');
            $table->unsignedInteger('embedding_tokens')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('books');
    }
};
