<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * `platform_links`: where a story is published officially, one row per platform (the keys of `config('bookflix.platforms')`). `latest_episode` is the
     * newest episode release data has named and when it was last asked (P9-R1). `user_follows`: a reader following a story on a platform; `opened_episode`
     * and `opened_at` are set by the "Continue on" link and cleared by the answer to the return prompt (P9-R5).
     */
    public function up(): void
    {
        Schema::create('platform_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->string('platform', 40);
            $table->text('series_url');
            $table->text('episode_url_template')->nullable();
            $table->json('regions')->nullable();
            $table->unsignedInteger('latest_episode')->nullable();
            $table->timestamp('latest_episode_checked_at')->nullable();
            $table->timestamps();

            $table->unique(['media_id', 'platform']);
        });

        Schema::create('user_follows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->string('platform', 40);
            $table->unsignedInteger('last_episode_read')->nullable();
            $table->boolean('notify')->default(true);
            $table->unsignedInteger('opened_episode')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'media_id', 'platform']);
            // The followers of a story on a platform (the new-episode check) and the foreign key.
            $table->index(['media_id', 'platform']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_follows');
        Schema::dropIfExists('platform_links');
    }
};
