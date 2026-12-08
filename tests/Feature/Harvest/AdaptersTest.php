<?php

use App\Catalog\Data\ProviderRecord;
use App\Catalog\Providers\Gutenberg\GutenbergProvider;
use App\Catalog\Providers\Gutenberg\GutenbergRights;
use App\Catalog\Providers\StandardEbooks\StandardEbooksProvider;
use App\Enums\ContentFormat;
use App\Harvest\Adapters\DigitalComicMuseumAdapter;
use App\Harvest\Adapters\GutenbergAdapter;
use App\Harvest\Adapters\StandardEbooksAdapter;
use App\Harvest\Contracts\HarvestAdapter;
use App\Harvest\HarvestAdapters;
use App\Harvest\Models\Source;
use App\Harvest\SourceRefused;
use App\Reader\ContentFetchRefused;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

// Rights records come from Gutenberg's official mirror (its robot policy keeps automated requests off www.gutenberg.org).
const HARVEST_RDF_URL = 'https://mirror.cs.odu.edu/gutenberg-epub/84/pg84.rdf';

beforeEach(function () {
    Storage::fake('local');
});

function gutenbergRecord(string $id = '84'): ProviderRecord
{
    return new ProviderRecord('gutenberg', $id, ['Title' => 'Frankenstein'], "https://www.gutenberg.org/ebooks/{$id}", now()->toImmutable());
}

function comicsSource(array $attributes = []): Source
{
    return Source::factory()->create([
        'key' => 'digitalcomicmuseum',
        'adapter' => 'digitalcomicmuseum',
        'base_url' => 'https://comics.example',
        'jurisdiction' => 'US',
        'vetting' => ['feed_path' => '/feed.json'],
        ...$attributes,
    ]);
}

function comicRecord(string $fileUrl): ProviderRecord
{
    return new ProviderRecord('digitalcomicmuseum', '1', ['id' => '1', 'title' => 'A Comic', 'file_url' => $fileUrl, 'format' => 'cbz', 'license' => 'Public domain'], null, now()->toImmutable());
}

test('the Gutenberg adapter delegates to the provider and states the rights from the official record', function () {
    Http::fake([HARVEST_RDF_URL => Http::response(file_get_contents(base_path('tests/Fixtures/harvest/gutenberg-84.rdf')))]);
    $record = gutenbergRecord();
    $adapter = app(GutenbergAdapter::class);

    expect($adapter->key())->toBe('gutenberg')
        ->and($adapter->fileOffer($record)->url)->toBe('https://www.gutenberg.org/cache/epub/84/pg84-images-3.epub')
        ->and($adapter->fileOffer($record)->format)->toBe(ContentFormat::Epub)
        ->and($adapter->rights($record)->text)->toBe('Public domain in the USA.')
        ->and($adapter->rights($record)->evidenceUrl)->toBe(HARVEST_RDF_URL)
        ->and($adapter->rights($record)->jurisdiction)->toBe('US')
        ->and($adapter->allowedHosts())->toBe(config('bookflix.providers.gutenberg.allowed_hosts'))
        ->and($adapter->metadataProvider())->toBeInstanceOf(GutenbergProvider::class)
        ->and($adapter->normalize($record)->title)->toBe('Frankenstein');
});

test('a Gutenberg book with no record, or a record that cannot be read, has no rights statement', function (int $status, string $body) {
    Http::fake([HARVEST_RDF_URL => Http::response($body, $status)]);

    expect(app(GutenbergAdapter::class)->rights(gutenbergRecord())->text)->toBeNull();
})->with([
    'no record' => [404, ''],
    'not xml' => [200, '<html><body>Sign in</body></html'],
    'no rights element' => [200, '<?xml version="1.0"?><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#"></rdf:RDF>'],
]);

test('the Gutenberg adapter reads its pages from the official catalogue the provider keeps, with the run cursor', function () {
    $csv = "Text#,Type,Issued,Title,Language,Authors,Subjects,LoCC,Bookshelves\n"
        ."84,Text,2024-01-10,Frankenstein,en,\"Shelley, Mary Wollstonecraft, 1797-1851\",Horror tales,PR,\n"
        ."11,Text,2020-01-10,Alice,en,\"Carroll, Lewis, 1832-1898\",Fantasy fiction,PZ,\n";
    Storage::disk('local')->put('catalog-feeds/gutenberg/pg_catalog.csv.gz', gzencode($csv));
    Storage::disk('local')->put('catalog-feeds/gutenberg/pg_catalog.csv', $csv);
    $source = Source::factory()->create(['key' => 'gutenberg', 'adapter' => 'gutenberg', 'incremental' => ['since' => '2023-01-01T00:00:00+00:00']]);

    $batch = app(GutenbergAdapter::class)->fetch($source, null);

    expect(collect($batch->records)->map(fn (ProviderRecord $record) => $record->externalId)->all())->toBe(['84'])
        ->and($batch->notModified)->toBeFalse()
        ->and($batch->nextPageToken)->toBeNull();
    Http::assertNothingSent();
});

test('the Standard Ebooks adapter offers the feed epub with the entry rights text', function () {
    $record = new ProviderRecord('standardebooks', 'mary-shelley/frankenstein', ['title' => 'Frankenstein', 'rights' => 'Public domain in the US.', 'epub' => 'https://standardebooks.org/ebooks/mary-shelley/frankenstein/downloads/x.epub'], 'https://standardebooks.org/ebooks/mary-shelley/frankenstein', now()->toImmutable());
    $adapter = app(StandardEbooksAdapter::class);

    expect($adapter->key())->toBe('standardebooks')
        ->and($adapter->rights($record))->text->toBe('Public domain in the US.')->evidenceUrl->toBe('https://standardebooks.org/ebooks/mary-shelley/frankenstein')->jurisdiction->toBe('US')
        ->and($adapter->fileOffer($record)->format)->toBe(ContentFormat::Epub)
        ->and($adapter->fileOffer($record)->url)->toBe('https://standardebooks.org/ebooks/mary-shelley/frankenstein/downloads/x.epub')
        ->and($adapter->metadataProvider())->toBeInstanceOf(StandardEbooksProvider::class);
    Http::assertNothingSent();
});

test('a Standard Ebooks entry with no rights text has no statement', function () {
    $record = new ProviderRecord('standardebooks', 'a/b', ['title' => 'B', 'rights' => '  ', 'epub' => null], null, now()->toImmutable());

    expect(app(StandardEbooksAdapter::class)->rights($record)->text)->toBeNull()
        ->and(app(StandardEbooksAdapter::class)->fileOffer($record))->toBeNull();
});

test('the comics skeleton sends If-None-Match, stores no records on 304 and reads fixture records otherwise', function () {
    $source = comicsSource(['incremental' => ['etag' => '"v1"']]);
    Http::fakeSequence('comics.example/feed.json')->push('', 304)->push(file_get_contents(base_path('tests/Fixtures/harvest/dcm-feed.json')), 200, ['ETag' => '"v2"']);
    $adapter = app(DigitalComicMuseumAdapter::class)->forSource($source);

    expect($adapter->fetch($source, null)->notModified)->toBeTrue();
    $batch = $adapter->fetch($source, null);
    expect($batch->records)->toHaveCount(2)
        ->and($batch->validators['etag'])->toBe('"v2"')
        ->and($batch->records[0]->externalId)->toBe('1001')
        ->and($adapter->normalize($batch->records[0]))->title->toBe('The Lantern Keeper Comics No. 1')->mediaTypeSlug->toBe('comic-book')->publicationYear->toBe(1949)
        ->and($adapter->rights($batch->records[0]))->text->toBe('Public domain')->jurisdiction->toBe('US')
        ->and($adapter->fileOffer($batch->records[0]))->url->toBe('https://comics.example/files/lantern-keeper-1.cbz')->format->toBe(ContentFormat::Cbz)
        ->and($adapter->metadataProvider())->toBeNull();
    Http::assertSent(fn ($request) => $request->hasHeader('If-None-Match', '"v1"'));
    Http::assertSentCount(2);
});

test('the comics skeleton reads only one page and only a feed path on its own host', function () {
    Http::fake();

    expect(app(DigitalComicMuseumAdapter::class)->fetch(comicsSource(), 'next')->records)->toBe([]);
    expect(fn () => app(DigitalComicMuseumAdapter::class)->fetch(comicsSource(['key' => 'dcm2', 'vetting' => ['feed_path' => '//evil.example/feed.json']]), null))->toThrow(SourceRefused::class);
    Http::assertNothingSent();
});

test('an adapter never offers a file on a host it does not own', function () {
    $record = comicRecord('https://evil.example/a.cbz');
    $bound = app(DigitalComicMuseumAdapter::class)->forSource(comicsSource());

    expect(app(DigitalComicMuseumAdapter::class)->fileOffer($record))->toBeNull()
        ->and(app(DigitalComicMuseumAdapter::class)->fileOffer(comicRecord('https://comics.example/a.cbz')))->toBeNull()
        ->and($bound->fileOffer($record))->toBeNull()
        ->and($bound->fileOffer(comicRecord('http://comics.example/a.cbz')))->toBeNull()
        ->and($bound->fileOffer(comicRecord('https://reader@comics.example/a.cbz')))->toBeNull()
        ->and($bound->fileOffer(comicRecord('https://comics.example:8443/a.cbz')))->toBeNull()
        ->and($bound->fileOffer(comicRecord('https://comics.example/a.cbz'))?->url)->toBe('https://comics.example/a.cbz')
        ->and(app(GutenbergAdapter::class)->fileOffer(gutenbergRecord('not-a-number')))->toBeNull();
});

test('the comics skeleton offers files only on the source host and the file hosts its vetting lists', function () {
    $adapter = app(DigitalComicMuseumAdapter::class)->forSource(comicsSource(['vetting' => ['feed_path' => '/feed.json', 'file_hosts' => ['files.comics.example']]]));

    expect($adapter->allowedHosts())->toBe(['comics.example', 'files.comics.example'])
        ->and($adapter->fileOffer(comicRecord('https://files.comics.example/a.cbz'))?->url)->toBe('https://files.comics.example/a.cbz')
        ->and(app(DigitalComicMuseumAdapter::class)->allowedHosts())->toBe([]);
});

test('each source resolves its own configured adapter, bound to it, and an unknown adapter is refused', function () {
    $comics = comicsSource();

    expect(config('bookflix.harvest.adapters'))->toHaveKeys(['gutenberg', 'standardebooks', 'digitalcomicmuseum'])
        ->and(HarvestAdapters::for(Source::factory()->create(['key' => 'gutenberg', 'adapter' => 'gutenberg'])))->toBeInstanceOf(GutenbergAdapter::class)
        ->and(HarvestAdapters::for($comics))->toBeInstanceOf(HarvestAdapter::class)
        ->and(HarvestAdapters::for($comics)->allowedHosts())->toBe(['comics.example']);

    expect(fn () => HarvestAdapters::for(Source::factory()->create(['key' => 'other', 'adapter' => 'not-configured'])))->toThrow(InvalidArgumentException::class);
});

test('the rights reader for Gutenberg is the one FetchContentFile uses', function () {
    expect(GutenbergRights::url('84'))->toBe(HARVEST_RDF_URL)
        ->and(GutenbergRights::parse(file_get_contents(base_path('tests/Fixtures/harvest/gutenberg-84.rdf'))))->toBe(['Public domain in the USA.'])
        ->and(file_get_contents(app_path('Jobs/FetchContentFile.php')))->toContain('GutenbergRights::parse(')->toContain('GutenbergRights::url(');

    expect(fn () => GutenbergRights::parse('not xml'))->toThrow(ContentFetchRefused::class, 'Project Gutenberg\'s record of this book could not be read.');
});
