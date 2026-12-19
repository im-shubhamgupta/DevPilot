<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Logbook index tables. The Markdown files on disk are the source of truth;
 * these tables are a rebuildable index (see `php artisan logbook:reindex`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('logbook_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('path', 512);
            $table->string('title', 255);
            // Lower-case lookup keys used to resolve [[wiki links]].
            $table->string('title_key', 255);
            $table->string('path_key', 512);
            $table->longText('content');
            $table->char('content_hash', 64);
            $table->unsignedInteger('size_bytes');
            $table->timestamps();

            $table->unique(['project_id', 'path']);
            $table->index(['project_id', 'title_key']);
            $table->index(['project_id', 'path_key']);

            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $table->fullText(['title', 'content']);
            }
        });

        Schema::create('logbook_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('note_id')->constrained('logbook_notes')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('target_key', 512);

            $table->index(['project_id', 'target_key']);
            $table->index('note_id');
        });

        Schema::create('logbook_tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('note_id')->constrained('logbook_notes')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('tag', 100);

            $table->unique(['note_id', 'tag']);
            $table->index(['project_id', 'tag']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('logbook_tags');
        Schema::dropIfExists('logbook_links');
        Schema::dropIfExists('logbook_notes');
    }
};
