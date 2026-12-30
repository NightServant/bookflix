<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('content_licenses', function (Blueprint $table) {
            $table->id();
            $table->string('licensor');
            $table->enum('rights', ['stream', 'stream_download']);
            $table->boolean('worldwide')->default(false);
            $table->json('territories')->default('[]');
            $table->date('starts_on');
            $table->date('ends_on')->index();
            $table->text('revenue_terms')->nullable();
            $table->string('agreement_path')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('expiry_warned_at')->nullable();
            $table->timestamp('expired_handled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('content_license_media', function (Blueprint $table) {
            $table->foreignId('content_license_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->primary(['content_license_id', 'media_id']);
            $table->index('media_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('content_license_media');
        Schema::dropIfExists('content_licenses');
    }
};
