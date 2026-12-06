<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Where a hosted file is in the public domain or licensed, as a plain place phrase such as "the United States" (Task 7.5, P7-R9). Null until an
     * admin records it; the story page then falls back to the license text. No row is backfilled.
     */
    public function up(): void
    {
        Schema::table('content_sources', function (Blueprint $table) {
            $table->string('jurisdiction', 120)->nullable()->after('license');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('content_sources', function (Blueprint $table) {
            $table->dropColumn('jurisdiction');
        });
    }
};
