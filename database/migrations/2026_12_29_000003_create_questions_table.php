<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every question is logged: this is your source for cost tracking and debugging.
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained()->cascadeOnDelete();
            $table->text('question');
            $table->string('mode', 10); // book | beyond
            $table->json('retrieved')->nullable(); // [{id, page_start, page_end, distance, pinned}]
            $table->json('answer')->nullable();
            $table->text('raw_answer')->nullable();
            $table->string('model');
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->decimal('cost_inr', 10, 4)->default(0);
            $table->unsignedInteger('latency_ms')->default(0);
            $table->tinyInteger('rating')->nullable(); // -1 / 1, set from the UI
            $table->string('source', 10)->default('web'); // web | cli | eval
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('questions');
    }
};
