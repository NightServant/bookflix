<?php

use App\Harvest\Models\HarvestFile;
use App\Harvest\Models\HarvestRun;
use App\Harvest\Models\LicenseEvidence;
use App\Harvest\Models\Promotion;
use App\Harvest\Models\RawRecord;
use App\Harvest\Models\Source;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('the harvest tables carry the brief columns', function (string $table, array $columns) {
    expect(Schema::connection('harvest')->hasColumns($table, $columns))->toBeTrue();
})->with([
    ['sources', ['name', 'base_url', 'access_type', 'license_policy', 'jurisdiction', 'rate_limit_per_minute', 'terms_checked_at', 'approved_by', 'approved_at', 'enabled']],
    ['harvest_runs', ['source_id', 'started_at', 'finished_at', 'status', 'counts', 'error']],
    ['raw_records', ['source_id', 'external_id', 'payload', 'checksum', 'fetched_at']],
    ['files', ['raw_record_id', 'format', 'source_url', 'storage_key', 'sha256', 'bytes', 'detected_mime', 'scanned_at', 'status']],
    ['license_evidence', ['raw_record_id', 'license', 'rights_statement', 'evidence_url', 'jurisdiction', 'auto_assessment', 'reviewer', 'decision', 'decided_at']],
    ['promotions', ['raw_record_id', 'bookflix_media_id', 'promoted_by', 'promoted_at']],
]);

test('the named additions are there too', function (string $table, array $columns) {
    expect(Schema::connection('harvest')->hasColumns($table, $columns))->toBeTrue();
})->with([
    ['sources', ['key', 'adapter', 'cadence', 'vetting', 'incremental', 'consecutive_failures', 'paused_at', 'max_files', 'max_bytes']],
    ['harvest_runs', ['report']],
    ['raw_records', ['state']],
    ['files', ['failure_reason', 'scan_status']],
]);

test('a record is unique per source and external id', function () {
    $record = RawRecord::factory()->create(['external_id' => '84']);

    expect(fn () => RawRecord::factory()->create(['source_id' => $record->source_id, 'external_id' => '84']))->toThrow(QueryException::class);
});

test('a new source, record and file start switched off, new and unscanned', function () {
    $file = HarvestFile::factory()->create();
    $source = $file->rawRecord->source;

    expect($source->fresh())
        ->enabled->toBeFalse()
        ->approved_by->toBeNull()
        ->approved_at->toBeNull()
        ->cadence->toBe('daily')
        ->consecutive_failures->toBe(0)
        ->and($file->rawRecord->fresh()->state->value)->toBe('new')
        ->and($file->fresh())->status->value->toBe('queued')->scan_status->toBe('not_scanned');
});

test('models live on the harvest connection and nothing joins production', function () {
    foreach ([Source::class, HarvestRun::class, RawRecord::class, HarvestFile::class, LicenseEvidence::class, Promotion::class] as $model) {
        expect((new $model)->getConnectionName())->toBe('harvest');
    }

    expect((new HarvestFile)->getTable())->toBe('files')
        ->and(Schema::connection('harvest')->hasTable('media'))->toBeFalse()
        ->and(Schema::connection('harvest')->hasTable('users'))->toBeFalse();
});

test('no foreign key on the harvest side points outside it', function () {
    $targets = collect(DB::connection('harvest')->select(<<<'SQL'
        select distinct ccu.table_name as target
        from information_schema.table_constraints tc
        join information_schema.constraint_column_usage ccu on ccu.constraint_name = tc.constraint_name
        where tc.constraint_type = 'FOREIGN KEY' and tc.table_schema = 'public'
    SQL))->pluck('target')->sort()->values()->all();

    expect($targets)->toBe(['raw_records', 'sources']);
});

test('the dedupe key has its own index', function () {
    $indexes = collect(DB::connection('harvest')->select("select indexdef from pg_indexes where tablename = 'raw_records'"))->pluck('indexdef');

    expect($indexes->contains(fn (string $definition) => str_contains($definition, "'dedupe_key'")))->toBeTrue();
});

test('the harvest disk is private and has no url', function () {
    expect(config('filesystems.disks.harvest-raw.url'))->toBeNull()
        ->and(config('filesystems.disks.harvest-raw.serve'))->toBeFalse()
        ->and(config('filesystems.disks.harvest-raw.visibility'))->toBe('private');
});

test('the harvest switches start off', function () {
    expect(config('bookflix.harvest.enabled'))->toBeFalse()
        ->and(config('bookflix.harvest.auto_approve'))->toBeFalse()
        ->and(config('bookflix.harvest.queue'))->toBe('harvest')
        ->and(config('bookflix.harvest.breaker_threshold'))->toBe(5);
});

test('horizon runs one harvest worker on its own queue', function () {
    expect(config('horizon.defaults.harvest'))->toMatchArray(['queue' => ['harvest'], 'maxProcesses' => 1, 'timeout' => 600]);

    foreach (array_keys(config('horizon.environments')) as $environment) {
        expect(config("horizon.environments.{$environment}.harvest"))->not->toBeNull();
    }
});

test('the harvest scheduler entry only runs when HARVEST_ENABLED is true', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->description, 'harvest:dispatch'));

    expect($event)->not->toBeNull()
        ->and(config('bookflix.harvest.enabled'))->toBeFalse()
        ->and($event->filtersPass(app()))->toBeFalse();

    config(['bookflix.harvest.enabled' => true]);

    expect($event->filtersPass(app()))->toBeTrue();
});
