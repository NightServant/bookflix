<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const OLD = ['epub', 'pdf', 'cbz', 'cbr', 'images', 'url'];

    private const NEW = ['epub', 'mobi', 'fb2', 'pdf', 'cbz', 'cbr', 'images', 'url'];

    /**
     * A reader's own MOBI, AZW3 or FB2 book (Task 7.1, P7-R1): `content_sources.format` takes `mobi` and `fb2`. No stored row changes.
     */
    public function up(): void
    {
        $this->constrain(self::NEW);
    }

    /**
     * Refuses to run while a MOBI or FB2 row exists, rather than delete or relabel a reader's file.
     */
    public function down(): void
    {
        if (DB::table('content_sources')->whereIn('format', ['mobi', 'fb2'])->exists()) {
            throw new RuntimeException('content_sources still holds MOBI or FB2 files; remove them before rolling this back.');
        }

        $this->constrain(self::OLD);
    }

    /**
     * @param  list<string>  $values
     */
    private function constrain(array $values): void
    {
        $list = implode(', ', array_map(fn (string $value): string => "'{$value}'", $values));

        DB::statement('alter table content_sources drop constraint if exists content_sources_format_check');
        DB::statement("alter table content_sources add constraint content_sources_format_check check (format::text in ({$list}))");
    }
};
