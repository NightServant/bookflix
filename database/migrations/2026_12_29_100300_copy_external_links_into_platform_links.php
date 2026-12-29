<?php

use App\Platforms\CopyExternalLinks;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The verified links to a known platform are copied into `platform_links`; `content_sources` is not touched (D2-20). A fresh database has none.
     */
    public function up(): void
    {
        app(CopyExternalLinks::class)->run();
    }

    /**
     * Reverse the migrations. Nothing to undo: the original rows never changed, and the copies go with their table.
     */
    public function down(): void {}
};
