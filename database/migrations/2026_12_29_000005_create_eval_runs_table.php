<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('eval_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('status', 20)->default('queued'); // queued | running | done | failed
            $table->text('error')->nullable();
            $table->json('questions');
            $table->json('settings')->nullable(); // snapshot of chunk size, top_k, model...
            $table->json('results')->nullable();
            $table->unsignedInteger('passed')->default(0);
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('done')->default(0);
            $table->decimal('cost_inr', 10, 4)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eval_runs');
    }
};
