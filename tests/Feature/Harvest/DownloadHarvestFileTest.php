<?php

use App\Enums\ContentFormat;
use App\Harvest\Contracts\FileScanner;
use App\Harvest\Enums\FileStatus;
use App\Harvest\Enums\RecordState;
use App\Harvest\Jobs\DownloadHarvestFile;
use App\Harvest\Jobs\RunHarvest;
use App\Harvest\Models\HarvestFile;
use App\Harvest\Models\RawRecord;
use App\Harvest\Models\Source;
use App\Harvest\Scanning\NullScanner;
use App\Harvest\Scanning\ScanResult;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Harvest\HarvestTesting;

beforeEach(function () {
    HarvestTesting::useFakeAdapter();
});

/**
 * The library serves a valid EPUB. Laravel answers with the first fake that matches, so a test that serves something else does not call this.
 */
function servesEpub(): string
{
    $bytes = tinyEpub();
    Http::fake(['library.example/*' => Http::response($bytes, 200)]);

    return $bytes;
}

function queuedFile(string $url, ContentFormat $format = ContentFormat::Epub, array $source = [], ?string $expectedSha = null): HarvestFile
{
    $source = HarvestTesting::approvedSource('demo', $source);
    $record = RawRecord::factory()->for($source)->create([
        'state' => RecordState::Queued,
        'payload' => ['provider' => 'demo', 'record' => ['title' => 'A Book'], 'source_url' => null, 'rights' => ['text' => 'Public domain in the USA.'],
            'file' => ['url' => $url, 'format' => $format->value, 'expected_sha256' => $expectedSha], 'normalized' => ['title' => 'A Book', 'creators' => [], 'isbns' => []]],
    ]);

    return HarvestFile::factory()->for($record, 'rawRecord')->create(['source_url' => $url, 'format' => $format]);
}

function zipWithEntry(string $name): string
{
    $path = (string) tempnam(sys_get_temp_dir(), 'hz');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString($name, 'hello');
    $zip->close();
    $bytes = (string) file_get_contents($path);
    unlink($path);

    return $bytes;
}

function download(HarvestFile $file): HarvestFile
{
    (new DownloadHarvestFile($file->raw_record_id))->handle(app(FileScanner::class));

    return $file->refresh();
}

test('the null scanner is the default and never claims a file is clean', function () {
    expect(app(FileScanner::class))->toBeInstanceOf(NullScanner::class)
        ->and(app(FileScanner::class)->scan(__FILE__))->toBe(ScanResult::NotScanned);
});

test('a valid epub is stored with its checksum, detected type and an honest not-scanned flag', function () {
    $bytes = servesEpub();
    $file = download(queuedFile('https://library.example/a.epub'));

    expect($file)->status->toBe(FileStatus::Downloaded)
        ->sha256->toBe(hash('sha256', $bytes))
        ->bytes->toBe(strlen($bytes))
        ->detected_mime->toBe('application/epub+zip')
        ->scan_status->toBe('not_scanned')
        ->scanned_at->toBeNull()
        ->failure_reason->toBeNull()
        ->and($file->storage_key)->toStartWith('raw/demo/')->toEndWith('.epub')
        ->and($file->rawRecord->state)->toBe(RecordState::Downloaded);
    Storage::disk('harvest-raw')->assertExists($file->storage_key);
    expect(Storage::disk('harvest-raw')->get($file->storage_key))->toBe($bytes);
});

test('the download names the harvester and its contact address', function () {
    servesEpub();
    download(queuedFile('https://library.example/a.epub'));

    Http::assertSent(fn ($request) => str_contains($request->header('User-Agent')[0] ?? '', 'Bookflix-Harvester') && str_contains($request->header('User-Agent')[0], 'ops@example.test'));
});

test('a clean scan is recorded with its time', function () {
    servesEpub();
    app()->bind(FileScanner::class, fn () => new class implements FileScanner
    {
        public function scan(string $path): ScanResult
        {
            return ScanResult::Clean;
        }
    });

    $file = download(queuedFile('https://library.example/a.epub'));

    expect($file)->status->toBe(FileStatus::Downloaded)->scan_status->toBe('clean')->scanned_at->not->toBeNull();
});

test('a bad file is quarantined, kept and never ready', function (string $bytes, string $reason) {
    Http::fake(['library.example/*' => Http::response($bytes, 200)]);

    $file = download(queuedFile('https://library.example/a.epub'));

    expect($file->status)->toBe(FileStatus::Quarantined)
        ->and($file->failure_reason)->toContain($reason)
        ->and($file->rawRecord->state)->toBe(RecordState::Quarantined)
        ->and($file->sha256)->toBe(hash('sha256', $bytes));
    Storage::disk('harvest-raw')->assertExists($file->storage_key);
    expect($file->storage_key)->toStartWith('quarantine/');
})->with([
    'html renamed to epub' => ['<html>not a book</html>', 'not an EPUB'],
    'zip slip' => fn () => [zipWithEntry('../evil.txt'), 'unsafe'],
    'zip that is not an epub' => fn () => [zipWithEntry('a.txt'), 'valid EPUB'],
]);

test('an infected file is quarantined', function () {
    servesEpub();
    app()->bind(FileScanner::class, fn () => new class implements FileScanner
    {
        public function scan(string $path): ScanResult
        {
            return ScanResult::Infected;
        }
    });

    $file = download(queuedFile('https://library.example/a.epub'));

    expect($file)->status->toBe(FileStatus::Quarantined)->failure_reason->toContain('malware')->scan_status->toBe('infected')
        ->and($file->storage_key)->toStartWith('quarantine/')
        ->and($file->rawRecord->state)->toBe(RecordState::Quarantined);
});

test('a file whose checksum is not the one the source published is quarantined', function () {
    servesEpub();
    $file = download(queuedFile('https://library.example/a.epub', expectedSha: str_repeat('0', 64)));

    expect($file)->status->toBe(FileStatus::Quarantined)->failure_reason->toContain('checksum');
});

test('a pdf and a comic archive are checked by their own bytes', function () {
    Http::fake([
        'library.example/good.pdf' => Http::response(tinyPdf(), 200),
        'library.example/fake.pdf' => Http::response('<html>pdf?</html>', 200),
        'library.example/good.cbz' => Http::response(zipWithEntry('01.png'), 200),
        'library.example/empty.cbz' => Http::response(zipWithEntry('notes.txt'), 200),
    ]);

    $pdf = download(queuedFile('https://library.example/good.pdf', ContentFormat::Pdf));
    expect($pdf)->status->toBe(FileStatus::Downloaded)->detected_mime->toBe('application/pdf')->and($pdf->storage_key)->toEndWith('.pdf');

    $fake = download(queuedFile('https://library.example/fake.pdf', ContentFormat::Pdf, ['key' => 'demo-fake']));
    expect($fake)->status->toBe(FileStatus::Quarantined)->failure_reason->toContain('not a PDF');

    $cbz = download(queuedFile('https://library.example/good.cbz', ContentFormat::Cbz, ['key' => 'demo-cbz']));
    expect($cbz)->status->toBe(FileStatus::Downloaded)->and($cbz->storage_key)->toEndWith('.cbz');

    $empty = download(queuedFile('https://library.example/empty.cbz', ContentFormat::Cbz, ['key' => 'demo-empty']));
    expect($empty)->status->toBe(FileStatus::Quarantined)->failure_reason->toContain('no pages');
});

test('a file on a host the adapter does not own, over the size cap, at a 404 or behind a redirect fails without being kept', function (string $url, array $fake, string $reason) {
    Http::fake($fake);
    config(['bookflix.harvest.max_file_mb' => 1]);

    $file = download(queuedFile($url));

    expect($file)->status->toBe(FileStatus::Failed)->storage_key->toBeNull()->failure_reason->toContain($reason)
        ->and($file->rawRecord->state)->toBe(RecordState::Queued)
        ->and(Storage::disk('harvest-raw')->allFiles())->toBe([]);
})->with([
    'another host' => ['https://evil.example/a.epub', [], 'address'],
    'plain http' => ['http://library.example/a.epub', [], 'address'],
    'too large by its header' => fn () => ['https://library.example/a.epub', ['library.example/*' => Http::response('x', 200, ['Content-Length' => 5000000])], 'too large'],
    'gone' => fn () => ['https://library.example/a.epub', ['library.example/*' => Http::response('', 404)], 'no longer'],
    'redirect' => fn () => ['https://library.example/a.epub', ['library.example/*' => Http::response('', 302, ['Location' => 'https://evil.example/a.epub'])], 'no longer'],
]);

test('a host on the exclusion list is never fetched, whatever the adapter says', function () {
    $file = queuedFile('https://library.example/a.epub');
    DB::connection('harvest')->table('files')->where('id', $file->id)->update(['source_url' => 'https://cdn.annas-archive.org/a.epub']);

    $file = download($file);

    expect($file)->status->toBe(FileStatus::Failed);
    Http::assertNothingSent();
});

test('nothing is downloaded while the harvester is off, the source may not run, or its requests for the minute are used up', function () {
    $off = queuedFile('https://library.example/a.epub');
    config(['bookflix.harvest.enabled' => false]);
    expect(download($off)->status)->toBe(FileStatus::Queued);

    config(['bookflix.harvest.enabled' => true]);
    Source::query()->whereKey($off->rawRecord->source_id)->update(['paused_at' => now()]);
    expect(download($off)->status)->toBe(FileStatus::Queued);

    $throttled = queuedFile('https://library.example/b.epub', source: ['key' => 'demo-slow', 'rate_limit_per_minute' => 1]);
    RateLimiter::hit('harvest-source:'.$throttled->rawRecord->source_id, 60);
    expect(download($throttled)->status)->toBe(FileStatus::Queued);

    Http::assertNothingSent();
});

test('a file that is no longer queued is not downloaded again', function () {
    servesEpub();
    $file = download(queuedFile('https://library.example/a.epub'));

    download($file);

    Http::assertSentCount(1);
});

test('a queued download that never ran is queued again by a later run of its source', function () {
    Bus::fake([DownloadHarvestFile::class]);
    $file = queuedFile('https://library.example/a.epub');
    DB::connection('harvest')->table('files')->where('id', $file->id)->update(['updated_at' => now()->subHours(2)]);
    $fresh = HarvestFile::factory()->for(RawRecord::factory()->for($file->rawRecord->source)->create(['state' => RecordState::Queued]), 'rawRecord')->create();

    (new RunHarvest($file->rawRecord->source_id))->handle();

    Bus::assertDispatched(DownloadHarvestFile::class, fn (DownloadHarvestFile $job) => $job->rawRecordId === $file->raw_record_id);
    Bus::assertNotDispatched(DownloadHarvestFile::class, fn (DownloadHarvestFile $job) => $job->rawRecordId === $fresh->raw_record_id);
});

test('the job waits for the source instead of failing when its requests are used up', function () {
    $job = new DownloadHarvestFile(1);

    expect($job->maxExceptions)->toBe(3)
        ->and($job->retryUntil()->isFuture())->toBeTrue()
        ->and($job->queue)->toBe('harvest')
        ->and($job->uniqueId())->toBe('1');
});
