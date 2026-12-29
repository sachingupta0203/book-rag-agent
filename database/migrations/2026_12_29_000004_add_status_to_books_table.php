<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ingesting from the web runs in a queued job, so a book now has a lifecycle:
        // queued -> processing -> ready (or failed), with progress the UI can show.
        Schema::table('books', function (Blueprint $table) {
            $table->string('status', 20)->default('ready')->after('author');
            $table->text('error')->nullable()->after('status');
            $table->unsignedInteger('chunks_total')->default(0)->after('error');
            $table->unsignedInteger('chunks_done')->default(0)->after('chunks_total');
            // Path of the uploaded file on the local disk (null for books ingested from the CLI).
            $table->string('file_path')->nullable()->after('source_file');
        });
    }

    public function down(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->dropColumn(['status', 'error', 'chunks_total', 'chunks_done', 'file_path']);
        });
    }
};
