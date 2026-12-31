<?php

use App\Actions\Reader\RecordContentFile;
use App\Catalog\Data\ProviderRecord;
use App\Catalog\Ingestion\IngestionPipeline;
use App\Catalog\Providers\Gutenberg\GutenbergProvider;
use App\Models\ExternalSource;
use App\Models\Media;
use Carbon\CarbonImmutable;
use Database\Seeders\MediaTypeSeeder;
use Illuminate\Support\Facades\DB;

/*
 * The catalogue walk talks to a database far away (Neon), so every query of an import costs a network round trip. This pins how many queries one
 * Gutenberg book takes: the import, its unverified file and the classification job the import queues, as the page job runs them.
 */

const IMPORT_QUERY_BUDGET = 20;

function gutenbergBook(string $id, string $title, string $subjects, string $shelves): ProviderRecord
{
    return new ProviderRecord('gutenberg', $id, [
        'Text#' => $id, 'Type' => 'Text', 'Issued' => '2024-01-10', 'Title' => $title, 'Language' => 'en',
        'Authors' => 'Doyle, Arthur Conan, 1859-1930; Paget, Sidney, 1860-1908 [Illustrator]',
        'Subjects' => $subjects, 'LoCC' => 'PR', 'Bookshelves' => $shelves,
    ], "https://www.gutenberg.org/ebooks/{$id}", CarbonImmutable::now());
}

/**
 * Import one record and record its file the way FetchProviderPage does for each record of a page (one pipeline for the whole page), returning
 * the statements run, the classification job the import queues included.
 *
 * @return list<string>
 */
function importCountingQueries(IngestionPipeline $pipeline, ProviderRecord $record): array
{
    $provider = app(GutenbergProvider::class);
    $source = ExternalSource::where('key', 'gutenberg')->firstOrFail();
    $queries = [];
    $counting = true;
    DB::listen(function ($query) use (&$queries, &$counting): void {
        if ($counting) {
            $queries[] = $query->sql;
        }
    });

    $pipeline->import($record, $provider);
    app(RecordContentFile::class)->handle($source, $record, $provider->contentFile($record), $pipeline->lastMediaId);
    $counting = false;

    return $queries;
}

beforeEach(function () {
    app(MediaTypeSeeder::class)->run();
    ExternalSource::where('key', 'gutenberg')->first() ?? ExternalSource::factory()->create(['key' => 'gutenberg', 'enabled' => true]);
});

test('one gutenberg book with several subjects stays within the query budget', function () {
    $pipeline = app(IngestionPipeline::class);

    // The catalogue already holds these creators and terms, as it does for every book after the first ones.
    importCountingQueries($pipeline, gutenbergBook('100', 'The Sign of the Four', 'Detective and mystery stories; Holmes, Sherlock (Fictitious character) -- Fiction; London (England) -- Fiction; Adventure stories', 'Detective Fiction; Best Books Ever Listings'));

    $queries = importCountingQueries($pipeline, gutenbergBook('101', 'The Hound of the Baskervilles', 'Detective and mystery stories; Holmes, Sherlock (Fictitious character) -- Fiction; Dartmoor (England) -- Fiction; Ghost stories; Adventure stories', 'Detective Fiction; Gothic Fiction; Best Books Ever Listings'));

    $media = Media::where('title', 'The Hound of the Baskervilles')->firstOrFail();

    expect($media->creators->pluck('name')->all())->toContain('Arthur Conan Doyle', 'Sidney Paget')
        ->and(count($queries))->toBeLessThanOrEqual(IMPORT_QUERY_BUDGET, count($queries).' queries:'.PHP_EOL.implode(PHP_EOL, $queries));
});
