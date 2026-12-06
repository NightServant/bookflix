<?php

use App\Enums\ContentStatus;
use App\Harvest\DuplicateOf;
use App\Harvest\Enums\FileStatus;
use App\Harvest\Enums\RecordState;
use App\Harvest\HarvestDeduplicator;
use App\Harvest\HarvestEnricher;
use App\Harvest\HarvestPipeline;
use App\Harvest\Jobs\RunHarvest;
use App\Harvest\Models\HarvestFile;
use App\Harvest\Models\RawRecord;
use App\Models\ContentSource;
use App\Models\ExternalSource;
use App\Models\Media;
use App\Models\MediaExternalId;
use Database\Seeders\MediaTypeSeeder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\Harvest\FakeHarvestAdapter;
use Tests\Support\Harvest\HarvestTesting;

beforeEach(function () {
    HarvestTesting::useFakeAdapter();
    app(MediaTypeSeeder::class)->run();
});

/**
 * A harvested record with a downloaded file, in the given state.
 *
 * @param  list<string>  $creators
 * @param  list<string>  $isbns
 */
function harvestedRecord(string $title, RecordState $state, ?string $sha = null, array $creators = ['Ada Example'], array $isbns = [], string $externalId = ''): RawRecord
{
    $source = HarvestTesting::approvedSource('demo-'.fake()->unique()->numberBetween(1, 1_000_000));
    $record = RawRecord::factory()->for($source)->create([
        'external_id' => $externalId !== '' ? $externalId : (string) fake()->unique()->numberBetween(1, 1_000_000),
        'state' => $state,
        'payload' => [
            'provider' => 'demo',
            'record' => ['title' => $title],
            'source_url' => null,
            'file' => ['url' => 'https://library.example/a.epub', 'format' => 'epub', 'expected_sha256' => null],
            'rights' => ['text' => 'Public domain in the USA.', 'evidence_url' => null, 'jurisdiction' => 'US'],
            'normalized' => [
                'title' => $title,
                'creators' => $creators,
                'isbns' => $isbns,
                'media_type' => 'novel',
                'year' => null,
                'dedupe_key' => HarvestDeduplicator::key($title, $creators),
            ],
        ],
    ]);
    HarvestFile::factory()->for($record, 'rawRecord')->create(['status' => FileStatus::Downloaded, 'sha256' => $sha ?? hash('sha256', $title.random_bytes(8)), 'bytes' => 100, 'storage_key' => 'raw/demo/'.$record->id.'.epub']);

    return $record->fresh(['file', 'source']);
}

function readyRecord(string $title, ?string $sha = null, array $creators = ['Ada Example'], array $isbns = []): RawRecord
{
    return harvestedRecord($title, RecordState::Ready, $sha, $creators, $isbns);
}

function recordWithFile(string $title, ?string $sha = null, array $creators = ['Ada Example'], array $isbns = [], string $externalId = ''): RawRecord
{
    return harvestedRecord($title, RecordState::Downloaded, $sha, $creators, $isbns, $externalId);
}

function productionStory(string $title, ?string $isbn = null, array $attributes = []): Media
{
    $media = Media::factory()->create(['title' => $title, ...$attributes]);

    if ($isbn !== null) {
        $source = ExternalSource::query()->where('key', 'isbn')->first() ?? ExternalSource::factory()->create(['key' => 'isbn']);
        $media->externalIds()->save(MediaExternalId::factory()->make(['external_source_id' => $source->id, 'external_id' => $isbn]));
    }

    return $media;
}

test('the dedupe key is the plain title and the first creator\'s last name', function () {
    expect(HarvestDeduplicator::key('Frankenstein; or, The Modern Prometheus', ['Mary Shelley']))->toBe('frankenstein or the modern prometheus|shelley')
        ->and(HarvestDeduplicator::key('  Les Misérables!! ', ['Victor Hugo', 'Someone Else']))->toBe('les miserables|hugo')
        ->and(HarvestDeduplicator::key('Anonymous Tales', []))->toBe('anonymous tales|')
        ->and(HarvestDeduplicator::key('  ', ['Ada Example']))->toBeNull();
});

test('the same bytes under another title are a checksum duplicate', function () {
    $first = readyRecord('One', sha: str_repeat('a', 64));
    $second = recordWithFile('Other title', sha: str_repeat('a', 64));

    expect(app(HarvestDeduplicator::class)->check($second))->toMatchObject(['kind' => 'checksum', 'side' => 'harvest', 'reference' => (string) $first->id]);
});

test('the same normalized title and author across two sources are a duplicate', function () {
    readyRecord('Frankenstein; or, The Modern Prometheus', creators: ['Mary Shelley']);
    $other = recordWithFile('Frankenstein or The Modern Prometheus!', creators: ['Mary W. Shelley']);

    expect(app(HarvestDeduplicator::class)->check($other)->kind)->toBe('title_author');
});

test('a shared ISBN is an identifier duplicate', function () {
    $first = readyRecord('Dracula', isbns: ['9780141439846']);
    $other = recordWithFile('Dracula: A Novel', creators: ['Bram Stoker'], isbns: ['9780000000001', '9780141439846']);

    expect(app(HarvestDeduplicator::class)->check($other))->toMatchObject(['kind' => 'identifier', 'side' => 'harvest', 'reference' => (string) $first->id]);
});

test('a record is never its own duplicate, and blocked, quarantined or duplicate records do not count', function (RecordState $state) {
    harvestedRecord('Shared Title', $state, sha: str_repeat('b', 64));
    $record = recordWithFile('Shared Title', sha: str_repeat('b', 64));

    expect(app(HarvestDeduplicator::class)->check($record))->toBeNull();
})->with([RecordState::Blocked, RecordState::Quarantined, RecordState::Duplicate, RecordState::NeedsReview]);

test('a work already in production is found through the production deduplicator, with no cross-connection query', function () {
    $media = productionStory('Dracula', '9780141439846');
    $record = recordWithFile('Dracula', isbns: ['9780141439846']);

    DB::connection('harvest')->enableQueryLog();
    $verdict = app(HarvestDeduplicator::class)->check($record);

    expect($verdict)->toMatchObject(['side' => 'production', 'reference' => (string) $media->id])
        ->and(collect(DB::connection('harvest')->getQueryLog())->pluck('query')->filter(fn (string $query) => str_contains($query, 'media')))->toBeEmpty();
});

test('the same source record already imported into the catalogue is found by its provider id', function () {
    $media = productionStory('Some Other Title');
    $media->externalIds()->save(MediaExternalId::factory()->make(['external_source_id' => ExternalSource::factory()->create(['key' => 'demo'])->id, 'external_id' => '84']));

    expect(app(HarvestDeduplicator::class)->check(recordWithFile('Frankenstein', externalId: '84')))->toMatchObject(['kind' => 'identifier', 'side' => 'production', 'reference' => (string) $media->id]);
});

test('a unique record becomes ready and a duplicate never does', function () {
    $unique = recordWithFile('A Brand New Tale');
    HarvestPipeline::afterDownload($unique);
    expect($unique->fresh()->state)->toBe(RecordState::Ready);

    $dupe = recordWithFile('A Brand New Tale');
    HarvestPipeline::afterDownload($dupe);
    expect($dupe->fresh())->state->toBe(RecordState::Duplicate)
        ->and($dupe->fresh()->payload['duplicate_of'])->toBe(['kind' => 'title_author', 'side' => 'harvest', 'reference' => (string) $unique->id]);
});

test('a story already in production is a duplicate only when it already has a hosted reading file', function () {
    $bare = productionStory('Carmilla', '9780000000002');
    $record = recordWithFile('Carmilla', isbns: ['9780000000002']);
    HarvestPipeline::afterDownload($record);
    expect($record->fresh())->state->toBe(RecordState::Ready)
        ->and($record->fresh()->payload['production_match'])->toBe($bare->id);

    $hosted = productionStory('Uncle Silas', '9780000000003');
    ContentSource::factory()->for($hosted)->publicDomain()->verified()->create(['status' => ContentStatus::Ready, 'storage_path' => 'content/pd/x.epub']);
    $again = recordWithFile('Uncle Silas', isbns: ['9780000000003']);
    HarvestPipeline::afterDownload($again);
    expect($again->fresh())->state->toBe(RecordState::Duplicate)
        ->and($again->fresh()->payload['duplicate_of']['side'])->toBe('production');
});

test('enrichment copies only a description and a cover url from the matching production story', function () {
    Http::fake();
    productionStory('The Moonstone', '9780000000004', ['description' => 'A diamond goes missing.', 'cover_url' => 'https://covers.openlibrary.org/b/id/1-L.jpg']);
    $record = recordWithFile('The Moonstone', isbns: ['9780000000004']);

    app(HarvestEnricher::class)->enrich($record);

    expect($record->fresh()->payload['enriched'])->toEqual(['description' => 'A diamond goes missing.', 'cover_url' => 'https://covers.openlibrary.org/b/id/1-L.jpg'])->toHaveCount(2);
    Http::assertNothingSent();
});

test('a record with nothing in production is not enriched', function () {
    $record = recordWithFile('An Unknown Pamphlet');

    app(HarvestEnricher::class)->enrich($record);

    expect($record->fresh()->payload)->not->toHaveKey('enriched');
});

test('a run stores the dedupe key with the normalized record', function () {
    Bus::fake();
    $source = HarvestTesting::approvedSource();
    FakeHarvestAdapter::$records = [HarvestTesting::record('1', 'Frankenstein; or, The Modern Prometheus', payload: ['creators' => ['Mary Shelley']])];

    (new RunHarvest($source->id))->handle();

    expect(RawRecord::query()->sole()->payload['normalized']['dedupe_key'])->toBe('frankenstein or the modern prometheus|shelley');
});

test('the duplicate verdict is a plain value', function () {
    $verdict = new DuplicateOf('checksum', 'harvest', '12');

    expect($verdict->toArray())->toBe(['kind' => 'checksum', 'side' => 'harvest', 'reference' => '12']);
});
