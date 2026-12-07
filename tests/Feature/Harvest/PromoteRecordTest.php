<?php

use App\Catalog\Ingestion\IngestionPipeline;
use App\Enums\AccessType;
use App\Enums\ContentStatus;
use App\Harvest\AutoApproval;
use App\Harvest\Enums\FileStatus;
use App\Harvest\Enums\LicenseVerdict;
use App\Harvest\Enums\RecordState;
use App\Harvest\HarvestPipeline;
use App\Harvest\Jobs\PromoteRecord;
use App\Harvest\Models\Promotion;
use App\Harvest\Models\RawRecord;
use App\Jobs\ClassifyMedia;
use App\Models\ContentSource;
use App\Models\ExternalSource;
use App\Models\Media;
use App\Models\MediaExternalId;
use App\Models\User;
use App\Reader\ContentFetchRefused;
use Database\Seeders\MediaTypeSeeder;
use Illuminate\Queue\Middleware\FailOnException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Harvest\HarvestTesting;

/*
 * Promotion (Task 8.7, brief F5): an admin's Verify copies a ready harvested file into the catalogue. The record goes through the same import as
 * a catalogue sync, the file is copied (never moved) to the reader disk, and the reading file is verified by that admin. Nothing reaches the
 * network: the book's details come from the stored record.
 */

beforeEach(function () {
    HarvestTesting::useFakeAdapter();
    Http::preventStrayRequests();
    Bus::fake([ClassifyMedia::class]);
    Storage::fake(ContentSource::disk());
    app(MediaTypeSeeder::class)->run();
    // The catalogue's own migrations register Project Gutenberg.
    expect(ExternalSource::query()->where('key', 'gutenberg')->exists())->toBeTrue();
});

function promote(RawRecord $record, int $adminId): void
{
    (new PromoteRecord($record->id, $adminId))->handle(app(IngestionPipeline::class));
}

test('promotion copies the file to the reader disk and creates a verified reading file and a promotion row', function () {
    $admin = User::factory()->admin()->create();
    $record = HarvestTesting::harvested('Frankenstein', adapter: 'gutenberg');

    promote($record, $admin->id);

    $source = ContentSource::query()->where('external_key', 'gutenberg:'.$record->external_id)->firstOrFail();
    expect($source)->status->toBe(ContentStatus::Ready)
        ->access_type->toBe(AccessType::PublicDomain)
        ->verified_by->toBe($admin->id)
        ->verified_at->not->toBeNull()
        ->license->toBe('Public domain in the USA.')
        ->jurisdiction->toBe('US')
        ->checksum->toBe($record->file->sha256)
        ->byte_size->toBe($record->file->bytes)
        ->mime_type->toBe('application/epub+zip')
        ->failure_reason->toBeNull()
        ->and($source->storage_path)->toStartWith('content/pd/')->toEndWith('.epub')
        ->and($source->media->title)->toBe('Frankenstein');
    Storage::disk(ContentSource::disk())->assertExists($source->storage_path);
    expect(Storage::disk(ContentSource::disk())->get($source->storage_path))->toBe(Storage::disk('harvest-raw')->get($record->file->storage_key));
    Storage::disk('harvest-raw')->assertExists($record->file->storage_key);

    $promotion = Promotion::query()->where('raw_record_id', $record->id)->sole();
    expect($promotion)->bookflix_media_id->toBe($source->media_id)->promoted_by->toBe($admin->id)->promoted_at->not->toBeNull()
        ->and($record->fresh()->state)->toBe(RecordState::Promoted);
    Http::assertNothingSent();
});

test('a story the catalogue already holds gets the file, with no second story', function () {
    $admin = User::factory()->admin()->create();
    $record = HarvestTesting::harvested('Frankenstein', adapter: 'gutenberg');
    $media = Media::factory()->create(['title' => 'Frankenstein']);
    $media->externalIds()->save(MediaExternalId::factory()->make(['external_source_id' => ExternalSource::query()->where('key', 'gutenberg')->value('id'), 'external_id' => $record->external_id, 'media_id' => $media->id]));

    promote($record, $admin->id);

    expect(ContentSource::query()->sole()->media_id)->toBe($media->id)->and(Media::query()->count())->toBe(1);
});

test('promoting twice changes nothing the second time', function () {
    $admin = User::factory()->admin()->create();
    $record = HarvestTesting::harvested('Frankenstein', adapter: 'gutenberg');

    promote($record, $admin->id);
    $path = ContentSource::query()->sole()->storage_path;
    promote($record, $admin->id);

    expect(ContentSource::query()->count())->toBe(1)->and(ContentSource::query()->sole()->storage_path)->toBe($path)
        ->and(Promotion::query()->count())->toBe(1)
        ->and(Storage::disk(ContentSource::disk())->allFiles())->toHaveCount(1);
});

test('a record that is not ready is refused, and nothing reaches the catalogue', function (RecordState $state, ?FileStatus $file) {
    $admin = User::factory()->admin()->create();
    $record = HarvestTesting::harvested('Frankenstein', $state, adapter: 'gutenberg');

    if ($file !== null) {
        $record->file->update(['status' => $file]);
    }

    expect(fn () => promote($record, $admin->id))->toThrow(ContentFetchRefused::class);
    expect(Media::query()->count())->toBe(0)->and(ContentSource::query()->count())->toBe(0)->and(Promotion::query()->count())->toBe(0)
        ->and(Storage::disk(ContentSource::disk())->allFiles())->toBe([])
        ->and($record->fresh()->state)->toBe($state);
})->with([
    'quarantined' => [RecordState::Quarantined, null],
    'waiting for review' => [RecordState::NeedsReview, null],
    'a duplicate' => [RecordState::Duplicate, null],
    'ready, but the file is quarantined' => [RecordState::Ready, FileStatus::Quarantined],
]);

test('a promotion is refused for someone who is not an active admin', function (string $person) {
    $record = HarvestTesting::harvested('Frankenstein', adapter: 'gutenberg');
    $id = match ($person) {
        'reader' => User::factory()->create()->id,
        'deactivated admin' => User::factory()->admin()->create(['deactivated_at' => now()])->id,
        default => 999999,
    };

    expect(fn () => promote($record, $id))->toThrow(ContentFetchRefused::class, 'active admin');
    expect(ContentSource::query()->count())->toBe(0)->and($record->fresh()->state)->toBe(RecordState::Ready);
})->with(['reader', 'deactivated admin', 'nobody']);

test('a source with no catalogue import, or a catalogue that does not know the provider, is refused plainly', function () {
    $admin = User::factory()->admin()->create();
    $demo = HarvestTesting::harvested('A Demo Book');

    expect(fn () => promote($demo, $admin->id))->toThrow(ContentFetchRefused::class, 'catalogue import');

    ExternalSource::query()->where('key', 'gutenberg')->delete();
    $book = HarvestTesting::harvested('Frankenstein', adapter: 'gutenberg');
    expect(fn () => promote($book, $admin->id))->toThrow(ContentFetchRefused::class);
    expect(ContentSource::query()->count())->toBe(0);
});

test('a source put on the exclusion list after its file was harvested is refused, and nothing reaches the catalogue', function () {
    $admin = User::factory()->admin()->create();
    $record = HarvestTesting::harvested('Frankenstein', adapter: 'gutenberg');
    config(['bookflix.harvest.excluded_hosts' => [...config('bookflix.harvest.excluded_hosts'), 'gutenberg.org']]);

    expect(fn () => promote($record, $admin->id))->toThrow(ContentFetchRefused::class, 'gutenberg.org is on the list of sites Bookflix never uses.');
    expect(ContentSource::query()->count())->toBe(0)
        ->and(Promotion::query()->count())->toBe(0)
        ->and($record->fresh()->state)->toBe(RecordState::Ready);
});

test('a harvested file missing from the harvest store is refused, and nothing is marked ready', function () {
    $admin = User::factory()->admin()->create();
    $record = HarvestTesting::harvested('Frankenstein', adapter: 'gutenberg');
    Storage::disk('harvest-raw')->delete($record->file->storage_key);

    expect(fn () => promote($record, $admin->id))->toThrow(ContentFetchRefused::class, 'missing');
    expect(ContentSource::query()->where('status', ContentStatus::Ready->value)->exists())->toBeFalse()
        ->and(Promotion::query()->count())->toBe(0);
});

test('nothing is promoted while the harvester is off', function () {
    $admin = User::factory()->admin()->create();
    $record = HarvestTesting::harvested('Frankenstein', adapter: 'gutenberg');
    config(['bookflix.harvest.enabled' => false]);

    promote($record, $admin->id);

    expect(ContentSource::query()->count())->toBe(0)->and($record->fresh()->state)->toBe(RecordState::Ready);
});

test('a system promotion adds the file but leaves it for an admin to verify', function () {
    $record = HarvestTesting::harvested('Frankenstein', adapter: 'gutenberg');

    promote($record, 0);

    expect(ContentSource::query()->sole())->status->toBe(ContentStatus::Ready)->verified_by->toBeNull()->verified_at->toBeNull()
        ->and(Promotion::query()->sole()->promoted_by)->toBeNull()
        ->and($record->fresh()->state)->toBe(RecordState::Promoted);
});

test('auto approval is off by default, and never publishes an unscanned file even when switched on', function () {
    $record = HarvestTesting::harvested('Frankenstein');

    expect(config('bookflix.harvest.auto_approve'))->toBeFalse()->and(AutoApproval::allows($record))->toBeFalse();

    config(['bookflix.harvest.auto_approve' => true]);
    expect(AutoApproval::allows($record))->toBeFalse();

    $record->file->update(['scan_status' => 'clean', 'scanned_at' => now()]);
    expect(AutoApproval::allows($record->fresh(['file', 'evidence'])))->toBeTrue();

    $record->evidence->update(['auto_assessment' => LicenseVerdict::Review]);
    expect(AutoApproval::allows($record->fresh(['file', 'evidence'])))->toBeFalse();
});

test('a clean, allowed download is promoted by the system only when auto approval is on', function () {
    Bus::fake([PromoteRecord::class]);
    $record = HarvestTesting::harvested('Frankenstein', RecordState::Downloaded);
    $record->file->update(['scan_status' => 'clean', 'scanned_at' => now()]);

    HarvestPipeline::afterDownload($record->fresh());
    Bus::assertNotDispatched(PromoteRecord::class);

    $other = HarvestTesting::harvested('Carmilla', RecordState::Downloaded);
    $other->file->update(['scan_status' => 'clean', 'scanned_at' => now()]);
    config(['bookflix.harvest.auto_approve' => true]);
    HarvestPipeline::afterDownload($other->fresh());

    Bus::assertDispatched(PromoteRecord::class, fn (PromoteRecord $job) => $job->rawRecordId === $other->id && $job->adminId === 0);
});

test('the promotion job runs once per record on the harvest queue and fails at once on a refusal', function () {
    $job = new PromoteRecord(12, 3);

    expect($job->uniqueId())->toBe('12')->and($job->queue)->toBe('harvest')
        ->and(collect($job->middleware())->map(fn (object $middleware) => $middleware::class)->all())->toContain(FailOnException::class);
});
