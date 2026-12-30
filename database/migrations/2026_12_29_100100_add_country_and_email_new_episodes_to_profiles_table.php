<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * `country` is an ISO 3166-1 alpha-2 code the reader chooses in Settings (D2-21); null reads as "worldwide licences only". `email_new_episodes`
     * is an opt-in, so everyone starts without the emails.
     */
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->char('country', 2)->nullable();
            $table->boolean('email_new_episodes')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn(['country', 'email_new_episodes']);
        });
    }
};
