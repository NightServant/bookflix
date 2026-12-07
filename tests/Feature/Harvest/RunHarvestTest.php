<?php

use App\Catalog\Providers\ProviderUnavailable;
use App\Harvest\Enums\RecordState;
use App\Harvest\HarvestScheduler;
use App\Harvest\HarvestWorkQueueSource;
use App\Harvest\Jobs\DownloadHarvestFile;
use App\Harvest\Jobs\RunHarvest;
use App\Harvest\MissingHarvestContact;
use App\Harvest\Models\HarvestRun;
use App\Harvest\Models\RawRecord;
use App\Harvest\Models\Source;
use App\Harvest\Politeness;
use App\Harvest\SourceRefused;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Queue\Middleware\FailOnException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\Harvest\FakeHarvestAdapter;
use Tests\Support\Harvest\HarvestTesting;

beforeEach(function () {
    HarvestTesting::useFakeAdapter();
    Bus::fake([DownloadHarvestFile::class]);
});

function approvedSource(string $key, array $attributes = []): Source
{
    return HarvestTesting::approvedSource($key, $attributes);
}

function runHarvest(Source $source): HarvestRun
{
    (new RunHarvest($source->id))->handle();

    return HarvestRun::query()->where('source_id', $source->id)->latest('id')->firstOrFail();
}

test('a run stores new records, skips unchanged ones on the next run, and counts updates', function () {
    $source = approvedSource('demo');
    FakeHarvestAdapter::$records = [HarvestTesting::record('1', 'One'), HarvestTesting::record('2', 'Two')];

    expect(runHarvest($source)->counts)->toMatchArray(['fetched' => 2, 'new' => 2, 'updated' => 0, 'failed' => 0]);

    FakeHarvestAdapter::$records = [HarvestTesting::record('1', 'One'), HarvestTesting::record('2', 'Two, revised')];

    expect(runHarvest($source)->counts)->toMatchArray(['fetched' => 2, 'new' => 0, 'updated' => 1, 'failed' => 0])
        ->and(RawRecord::query()->where('external_id', '2')->first()->payload['record']['title'])->toBe('Two, revised')
        ->and(RawRecord::count())->toBe(2);
});

test('a stored record keeps the provider record, its file, a normalized summary and the stated rights, and an allowed one is queued', function () {
    $source = approvedSource('demo');
    FakeHarvestAdapter::$records = [HarvestTesting::record('7', 'Seven', payload: ['isbns' => ['9780141439471']])];

    runHarvest($source);
    $record = RawRecord::query()->sole();

    expect($record->payload)
        ->record->title->toBe('Seven')
        ->source_url->toBe('https://library.example/books/7')
        ->file->toBe(['url' => 'https://library.example/books/7.epub', 'format' => 'epub', 'expected_sha256' => null])
        ->rights->toBe(['text' => 'Public domain in the USA.', 'evidence_url' => 'https://library.example/rights/7', 'jurisdiction' => 'US'])
        ->and($record->payload['normalized'])->toMatchArray(['title' => 'Seven', 'creators' => ['Ada Example'], 'isbns' => ['9780141439471'], 'media_type' => 'novel'])
        ->and($record->checksum)->toHaveLength(64)
        ->and($record->state)->toBe(RecordState::Queued)
        ->and($record->evidence->rights_statement)->toBe('Public domain in the USA.')
        ->and($record->file->source_url)->toBe('https://library.example/books/7.epub');
    Bus::assertDispatched(DownloadHarvestFile::class, fn (DownloadHarvestFile $job) => $job->rawRecordId === $record->id);
});

test('a record with no file is stored but never assessed or downloaded', function () {
    $source = approvedSource('demo');
    FakeHarvestAdapter::$records = [HarvestTesting::record('8', 'No File', payload: ['file_url' => null])];

    runHarvest($source);

    expect(RawRecord::query()->sole()->state)->toBe(RecordState::New)
        ->and(FakeHarvestAdapter::$rightsLookups)->toBe(0);
    Bus::assertNotDispatched(DownloadHarvestFile::class);
});

test('a conditional request that answers not modified stores nothing and keeps the validators', function () {
    $source = approvedSource('demo', ['incremental' => ['etag' => '"v1"']]);
    FakeHarvestAdapter::$notModified = true;
    FakeHarvestAdapter::$validators = ['etag' => '"v1"'];

    $run = runHarvest($source);

    expect(RawRecord::count())->toBe(0)
        ->and($source->fresh()->incremental['etag'])->toBe('"v1"')
        ->and($run->status)->toBe('succeeded');
});

test('a finished walk keeps the new validators and the time it started, so the next walk asks only for changes', function () {
    $source = approvedSource('demo');
    FakeHarvestAdapter::$records = [HarvestTesting::record('1', 'One')];
    FakeHarvestAdapter::$validators = ['etag' => '"v9"'];

    $run = runHarvest($source);

    expect($source->fresh()->incremental)->toMatchArray(['etag' => '"v9"', 'since' => $run->started_at->toIso8601String()])
        ->and($source->fresh()->incremental)->not->toHaveKey('page_token');
});

test('an unapproved or excluded source never runs and a missing contact address stops the run', function () {
    $source = Source::factory()->create(['key' => 'demo']);
    (new RunHarvest($source->id))->handle();
    expect(HarvestRun::count())->toBe(0);

    DB::connection('harvest')->table('sources')->where('id', $source->id)->update(['enabled' => true, 'approved_at' => now(), 'approved_by' => 1, 'terms_checked_at' => now(), 'base_url' => 'https://libgen.is']);
    (new RunHarvest($source->id))->handle();
    expect(HarvestRun::count())->toBe(0)->and(FakeHarvestAdapter::$pageTokens)->toBe([]);

    $approved = approvedSource('demo2');
    config(['bookflix.harvest.contact_email' => null]);
    expect(fn () => (new RunHarvest($approved->id))->handle())->toThrow(MissingHarvestContact::class)
        ->and(HarvestRun::count())->toBe(0);
});

test('nothing runs while the harvester is switched off, even for an approved source', function () {
    $source = approvedSource('demo');
    FakeHarvestAdapter::$records = [HarvestTesting::record('1', 'One')];
    config(['bookflix.harvest.enabled' => false]);

    (new RunHarvest($source->id))->handle();

    expect(HarvestRun::count())->toBe(0)->and(RawRecord::count())->toBe(0)
        ->and(HarvestScheduler::dispatchDue())->toBe([]);
});

test('the user agent names Bookflix and the contact address from the environment', function () {
    config(['bookflix.harvest.contact_email' => 'ops@example.test']);
    expect(Politeness::userAgent())->toContain('Bookflix-Harvester')->toContain('ops@example.test');

    config(['bookflix.harvest.contact_email' => "ops@example.test\r\nX-Injected: 1"]);
    expect(fn () => Politeness::userAgent())->toThrow(MissingHarvestContact::class);
});

test('the run sends the harvester user agent and puts the old one back afterwards', function () {
    $source = approvedSource('demo');
    $before = config('bookflix.provider_user_agent');

    runHarvest($source);

    expect(FakeHarvestAdapter::$userAgents)->toHaveCount(1)
        ->and(FakeHarvestAdapter::$userAgents[0])->toContain('Bookflix-Harvester')->toContain('ops@example.test')
        ->and(config('bookflix.provider_user_agent'))->toBe($before);
});

test('five consecutive failures pause the source and raise a work queue item, a success resets the count', function () {
    $source = approvedSource('demo');
    FakeHarvestAdapter::$throws = new ProviderUnavailable('down');

    foreach (range(1, 4) as $_) {
        (new RunHarvest($source->id))->failed(new ProviderUnavailable('down'));
    }
    expect($source->fresh())->consecutive_failures->toBe(4)->paused_at->toBeNull();

    (new RunHarvest($source->id))->failed(new ProviderUnavailable('down'));
    expect($source->fresh()->paused_at)->not->toBeNull()->and($source->fresh()->canRun())->toBeFalse();

    $item = collect((new HarvestWorkQueueSource)->items())->first();
    expect($item->label)->toBe('Harvest paused: '.$source->name)
        ->and($item->severity)->toBe('error')
        ->and($item->area)->toBe('operations')
        ->and($item->count)->toBe(5)
        ->and($item->ctaUrl)->toBe(route('admin.content'));

    $other = approvedSource('other', ['consecutive_failures' => 3]);
    FakeHarvestAdapter::$throws = null;
    runHarvest($other);
    expect($other->fresh()->consecutive_failures)->toBe(0);
});

test('a missing contact address is not counted as a failed run of the source', function () {
    $source = approvedSource('demo');

    (new RunHarvest($source->id))->failed(new MissingHarvestContact('no contact'));

    expect($source->fresh()->consecutive_failures)->toBe(0);
});

test('an attempt that fails is recorded on its run and thrown again for the queue to retry', function () {
    $source = approvedSource('demo');
    FakeHarvestAdapter::$throws = new ProviderUnavailable('Provider answered HTTP 503.');

    expect(fn () => (new RunHarvest($source->id))->handle())->toThrow(ProviderUnavailable::class);

    expect(HarvestRun::query()->sole())->status->toBe('failed')->error->toContain('HTTP 503')->finished_at->not->toBeNull()
        ->and($source->fresh()->consecutive_failures)->toBe(0);
});

test('the job retries with growing pauses, once per source, on the harvest queue', function () {
    $job = new RunHarvest(42);

    expect($job->backoff())->toBe([60, 120, 240, 480])
        ->and($job->tries)->toBe(5)
        ->and($job->uniqueId())->toBe('42')
        ->and($job->queue)->toBe('harvest')
        ->and($job)->toBeInstanceOf(ShouldBeUnique::class);
});

test('a source that has used its requests for the minute defers the run and the next one continues from the same page', function () {
    $source = approvedSource('demo', ['rate_limit_per_minute' => 1]);
    FakeHarvestAdapter::$records = [HarvestTesting::record('1', 'One', payload: ['file_url' => null]), HarvestTesting::record('2', 'Two', payload: ['file_url' => null])];
    FakeHarvestAdapter::$pageSize = 1;

    $first = runHarvest($source);
    expect($first->status)->toBe('deferred')
        ->and($source->fresh()->incremental['page_token'])->toBe('1')
        ->and(RawRecord::count())->toBe(1);

    RateLimiter::clear('harvest-source:'.$source->id);
    $second = runHarvest($source);

    expect($second->status)->toBe('succeeded')
        ->and(FakeHarvestAdapter::$pageTokens)->toBe([null, '1'])
        ->and(RawRecord::count())->toBe(2)
        ->and($source->fresh()->incremental)->not->toHaveKey('page_token')
        ->and($source->fresh()->incremental['since'])->toBe($first->started_at->toIso8601String());
});

test('the file cap stops downloads and the report carries a projected cost line', function () {
    $source = approvedSource('demo', ['max_files' => 1]);
    FakeHarvestAdapter::$records = [HarvestTesting::record('1', 'One'), HarvestTesting::record('2', 'Two')];

    $run = runHarvest($source);

    Bus::assertDispatchedTimes(DownloadHarvestFile::class, 1);
    expect($run->report)->capped->toBeTrue()->files_in_store->toBe(1)
        ->and($run->report['projected']['line'])->toContain('storage price not set')->toContain('2 files')
        ->and($run->report['projected']['monthly_cost'])->toBeNull()
        ->and(RawRecord::query()->where('external_id', '2')->first()->state)->toBe(RecordState::New)
        ->and(FakeHarvestAdapter::$rightsLookups)->toBe(1);
});

test('the byte cap counts the files already stored and a set storage price gives a monthly figure', function () {
    config(['bookflix.harvest.storage_price_per_gb_month' => 0.02]);
    $source = approvedSource('demo', ['max_bytes' => 1000]);
    FakeHarvestAdapter::$records = [HarvestTesting::record('1', 'One')];
    runHarvest($source);
    RawRecord::query()->sole()->file->update(['bytes' => 1000, 'status' => 'downloaded']);

    FakeHarvestAdapter::$records = [HarvestTesting::record('1', 'One'), HarvestTesting::record('2', 'Two')];
    $run = runHarvest($source);

    Bus::assertDispatchedTimes(DownloadHarvestFile::class, 1);
    expect($run->report)->capped->toBeTrue()->bytes_in_store->toBe(1000)
        ->and($run->report['projected']['monthly_cost'])->toBeGreaterThan(0)
        ->and($run->report['projected']['line'])->not->toContain('storage price not set');
});

test('a changed record that already has its file keeps its state', function () {
    $source = approvedSource('demo');
    FakeHarvestAdapter::$records = [HarvestTesting::record('1', 'One')];
    runHarvest($source);
    RawRecord::query()->sole()->update(['state' => RecordState::Ready]);

    FakeHarvestAdapter::$records = [HarvestTesting::record('1', 'One, revised')];
    runHarvest($source);

    expect(RawRecord::query()->sole()->state)->toBe(RecordState::Ready);
    Bus::assertDispatchedTimes(DownloadHarvestFile::class, 1);
});

test('the scheduler dispatches only approved, enabled, unpaused sources that are due', function () {
    Bus::fake([RunHarvest::class]);
    $due = approvedSource('due');
    Source::factory()->create(['key' => 'unapproved']);
    approvedSource('paused', ['paused_at' => now()]);

    expect(HarvestScheduler::dispatchDue())->toBe([$due->id]);
    Bus::assertDispatchedTimes(RunHarvest::class, 1);
});

test('a source is due once its cadence has passed since the last run, and a deferred run is picked up at once', function () {
    Bus::fake([RunHarvest::class]);
    $daily = approvedSource('daily');
    $hourly = approvedSource('hourly', ['cadence' => 'hourly']);
    $deferred = approvedSource('deferred', ['cadence' => 'weekly']);
    $run = fn (Source $source, string $status, $at) => HarvestRun::create(['source_id' => $source->id, 'started_at' => $at, 'status' => $status, 'counts' => ['fetched' => 0, 'new' => 0, 'updated' => 0, 'failed' => 0]]);

    $run($daily, 'succeeded', now()->subHours(3));
    $run($hourly, 'succeeded', now()->subHours(3));
    $run($deferred, 'deferred', now()->subMinutes(2));

    expect(HarvestScheduler::dispatchDue())->toBe([$hourly->id, $deferred->id]);
});

test('the harvest work queue is empty while the harvester is off, and says so when its database cannot be reached', function () {
    approvedSource('paused', ['paused_at' => now(), 'consecutive_failures' => 5]);

    config(['bookflix.harvest.enabled' => false]);
    expect(iterator_to_array((new HarvestWorkQueueSource)->items()))->toBe([])
        ->and(config('bookflix.admin_work_queue_sources'))->toContain(HarvestWorkQueueSource::class);

    config(['bookflix.harvest.enabled' => true, 'database.connections.harvest.database' => 'bookflix_harvest_missing']);
    DB::purge('harvest');

    $items = collect((new HarvestWorkQueueSource)->items());
    expect($items)->toHaveCount(1)
        ->and($items->first())->label->toBe('Harvest database unreachable')->severity->toBe('error');
});

test('a source whose feed path is refused stops at once, and is counted once', function () {
    $source = approvedSource('demo');
    FakeHarvestAdapter::$throws = new SourceRefused('The comics feed path must be a path on the source\'s own https address.');

    expect(fn () => (new RunHarvest($source->id))->handle())->toThrow(SourceRefused::class);

    expect((new RunHarvest($source->id))->middleware()[0])->toBeInstanceOf(FailOnException::class);

    (new RunHarvest($source->id))->failed(new SourceRefused('refused'));
    expect($source->fresh()->consecutive_failures)->toBe(1);
});
