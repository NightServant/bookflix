<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Every cover is served from our own copy (owner, P6-R20), so each gets WebP widths, a srcset and a CDN-cached response, and a reader's
     * browser no longer contacts the catalog hosts. The policy stays per source: one row set back to `hotlink` hotlinks that source again (for
     * a provider whose terms do not allow keeping a copy). A data step, as for MangaDex, so a seeded database gets it without a re-seed.
     */
    public function up(): void
    {
        DB::table('external_sources')->where('cover_policy', 'hotlink')->update(['cover_policy' => 'cache', 'updated_at' => now()]);
    }

    /**
     * Back to the state before: MangaDex alone cached.
     */
    public function down(): void
    {
        DB::table('external_sources')->where('key', '!=', 'mangadex')->where('cover_policy', 'cache')->update(['cover_policy' => 'hotlink', 'updated_at' => now()]);
    }
};
