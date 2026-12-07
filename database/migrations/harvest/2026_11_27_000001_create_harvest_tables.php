<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The harvester's six tables (brief F5, P8-R1), on the `harvest` connection only. Run with
 * `php artisan migrate --database=harvest --path=database/migrations/harvest`; plain `migrate` reads only the top level of database/migrations, so
 * it never touches this database. No foreign key leaves the harvest database: `sources.approved_by`, `license_evidence.reviewer`,
 * `promotions.bookflix_media_id` and `promotions.promoted_by` are plain numbers that name rows of the app's database. The keys inside it restrict
 * deletes, so nothing harvested is ever removed silently.
 */
return new class extends Migration
{
    protected $connection = 'harvest';

    public function up(): void
    {
        Schema::connection('harvest')->create('sources', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('name');
            $table->string('base_url', 2048);
            $table->string('adapter', 64);
            $table->string('access_type', 32);
            $table->string('license_policy', 64);
            $table->string('jurisdiction', 64)->nullable();
            $table->unsignedInteger('rate_limit_per_minute')->default(10);
            $table->string('cadence', 16)->default('daily');
            $table->jsonb('vetting')->nullable();
            $table->jsonb('incremental')->nullable();
            $table->timestamp('terms_checked_at')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->boolean('enabled')->default(false);
            $table->unsignedSmallInteger('consecutive_failures')->default(0);
            $table->timestamp('paused_at')->nullable();
            $table->unsignedInteger('max_files')->nullable();
            $table->unsignedBigInteger('max_bytes')->nullable();
            $table->timestamps();
        });

        Schema::connection('harvest')->create('harvest_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->constrained('sources')->restrictOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->string('status', 16);
            $table->jsonb('counts');
            $table->text('error')->nullable();
            $table->jsonb('report')->nullable();
            $table->timestamps();

            $table->index(['source_id', 'started_at']);
        });

        Schema::connection('harvest')->create('raw_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->constrained('sources')->restrictOnDelete();
            $table->string('external_id');
            $table->jsonb('payload');
            $table->char('checksum', 64);
            $table->timestamp('fetched_at');
            $table->string('state', 16)->default('new');
            $table->timestamps();

            $table->unique(['source_id', 'external_id']);
            $table->index('state');
            $table->rawIndex("(payload->'normalized'->>'dedupe_key')", 'raw_records_dedupe_key_index');
        });

        Schema::connection('harvest')->create('files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('raw_record_id')->unique()->constrained('raw_records')->restrictOnDelete();
            $table->string('format', 16);
            $table->string('source_url', 2048);
            $table->string('storage_key')->nullable();
            $table->char('sha256', 64)->nullable();
            $table->unsignedBigInteger('bytes')->nullable();
            $table->string('detected_mime', 128)->nullable();
            $table->string('scan_status', 16)->default('not_scanned');
            $table->timestamp('scanned_at')->nullable();
            $table->string('status', 16)->default('queued');
            $table->text('failure_reason')->nullable();
            $table->timestamps();

            $table->index('sha256');
        });

        Schema::connection('harvest')->create('license_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('raw_record_id')->unique()->constrained('raw_records')->restrictOnDelete();
            $table->string('license')->nullable();
            $table->text('rights_statement')->nullable();
            $table->string('evidence_url', 2048)->nullable();
            $table->string('jurisdiction', 64)->nullable();
            $table->string('auto_assessment', 16);
            $table->unsignedBigInteger('reviewer')->nullable();
            $table->string('decision', 16)->default('pending');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::connection('harvest')->create('promotions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('raw_record_id')->unique()->constrained('raw_records')->restrictOnDelete();
            $table->unsignedBigInteger('bookflix_media_id');
            $table->unsignedBigInteger('promoted_by')->nullable();
            $table->timestamp('promoted_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['promotions', 'license_evidence', 'files', 'raw_records', 'harvest_runs', 'sources'] as $table) {
            Schema::connection('harvest')->dropIfExists($table);
        }
    }
};
