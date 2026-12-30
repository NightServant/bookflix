<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A reader's bookmarks and highlights (with an optional note) in one book file. A place is an EPUB CFI, which only means something in the file it
     * was made in, so the reader shows a row only in its file; a file deleted since leaves the row without one, so the reader's own notes are kept
     * (and exported), as `reading_progress` keeps their place.
     */
    public function up(): void
    {
        Schema::create('reader_annotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->foreignId('content_source_id')->nullable()->constrained('content_sources')->nullOnDelete();
            $table->string('kind', 16);
            $table->text('cfi');
            $table->text('excerpt')->nullable();
            $table->text('note')->nullable();
            $table->string('chapter', 255)->nullable();
            $table->decimal('percent', 5, 2)->default(0);
            $table->timestamps();

            $table->index(['user_id', 'content_source_id']);
            $table->index('media_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reader_annotations');
    }
};
