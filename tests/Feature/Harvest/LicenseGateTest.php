<?php

use App\Harvest\Enums\LicenseVerdict;
use App\Harvest\Enums\RecordState;
use App\Harvest\Jobs\DownloadHarvestFile;
use App\Harvest\Jobs\RunHarvest;
use App\Harvest\LicenseGate;
use App\Harvest\Models\HarvestFile;
use App\Harvest\Models\LicenseEvidence;
use App\Harvest\Models\RawRecord;
use App\Harvest\Models\Source;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\Support\Harvest\FakeHarvestAdapter;
use Tests\Support\Harvest\HarvestTesting;

beforeEach(function () {
    HarvestTesting::useFakeAdapter();
});

function recordWithRights(?string $statement, ?string $jurisdiction = 'US', string $policy = 'us_public_domain', ?string $evidenceUrl = 'https://library.example/rights/1'): RawRecord
{
    $source = Source::factory()->approved()->create(['license_policy' => $policy]);

    return RawRecord::factory()->for($source)->create(['payload' => [
        'provider' => 'demo',
        'record' => ['title' => 'A Book'],
        'source_url' => 'https://library.example/books/1',
        'file' => ['url' => 'https://library.example/books/1.epub', 'format' => 'epub', 'expected_sha256' => null],
        'normalized' => ['title' => 'A Book', 'creators' => ['Ada Example'], 'isbns' => [], 'media_type' => 'novel', 'year' => null],
        'rights' => ['text' => $statement, 'evidence_url' => $evidenceUrl, 'jurisdiction' => $jurisdiction],
    ]]);
}

test('an ambiguous, empty or unknown rights statement is never downloaded', function (?string $statement) {
    Bus::fake();
    Http::fake();
    $record = recordWithRights($statement);

    $evidence = app(LicenseGate::class)->assess($record);

    expect($evidence->auto_assessment)->toBe(LicenseVerdict::Review)
        ->and($record->fresh()->state)->toBe(RecordState::NeedsReview)
        ->and($record->fresh()->file)->toBeNull();
    Http::assertNothingSent();
    Bus::assertNotDispatched(DownloadHarvestFile::class);
})->with([null, '', 'Some rights reserved', 'Licensed to the public, see page', 'Public domain in Canada']);

test('a matching statement is allowed and queues the download, a copyright statement is blocked', function () {
    Bus::fake();

    $allowed = app(LicenseGate::class)->assess($record = recordWithRights('Public domain in the USA.'));
    expect($allowed->auto_assessment)->toBe(LicenseVerdict::Allowed)
        ->and($record->fresh()->state)->toBe(RecordState::Queued)
        ->and($record->fresh()->file)->source_url->toBe('https://library.example/books/1.epub')->status->value->toBe('queued');
    Bus::assertDispatched(DownloadHarvestFile::class, fn (DownloadHarvestFile $job) => $job->rawRecordId === $record->id);

    $blocked = app(LicenseGate::class)->assess($other = recordWithRights('Copyrighted. Read the copyright notice inside the book.'));
    expect($blocked->auto_assessment)->toBe(LicenseVerdict::Blocked)->and($other->fresh()->state)->toBe(RecordState::Blocked);
    Bus::assertDispatchedTimes(DownloadHarvestFile::class, 1);
});

test('the wording Standard Ebooks and Gutenberg use is allowed, but only for the jurisdiction the policy lists', function (string $statement, ?string $jurisdiction, LicenseVerdict $verdict) {
    Bus::fake();

    expect(app(LicenseGate::class)->assess(recordWithRights($statement, $jurisdiction))->auto_assessment)->toBe($verdict);
})->with([
    'gutenberg' => ['Public domain in the USA.', 'US', LicenseVerdict::Allowed],
    'standard ebooks' => ['Public domain in the United States. Users located outside of the United States must check their local laws.', 'US', LicenseVerdict::Allowed],
    'another jurisdiction' => ['Public domain in the USA.', 'CA', LicenseVerdict::Review],
    'no jurisdiction' => ['Public domain in the USA.', null, LicenseVerdict::Review],
    'all rights reserved' => ['All rights reserved.', 'US', LicenseVerdict::Blocked],
]);

test('the open licence policy allows CC BY, sends non-commercial and no-derivatives licences to review and blocks a reserved one', function (string $statement, LicenseVerdict $verdict) {
    Bus::fake();

    expect(app(LicenseGate::class)->assess(recordWithRights($statement, 'US', 'cc_by_or_public_domain'))->auto_assessment)->toBe($verdict);
})->with([
    'cc by' => ['CC BY 4.0', LicenseVerdict::Allowed],
    'cc by-sa' => ['Creative Commons Attribution-ShareAlike 4.0', LicenseVerdict::Allowed],
    'cc by-nc' => ['CC BY-NC 4.0', LicenseVerdict::Review],
    'non commercial in words' => ['Creative Commons Attribution-NonCommercial 4.0', LicenseVerdict::Review],
    'no derivatives' => ['CC BY-ND 4.0', LicenseVerdict::Review],
    'a word with nd in it' => ['Public domain and free to share', LicenseVerdict::Allowed],
    'reserved' => ['All rights reserved', LicenseVerdict::Blocked],
]);

test('a source whose licence policy is not configured is never allowed', function () {
    Bus::fake();

    expect(app(LicenseGate::class)->assess(recordWithRights('Public domain in the USA.', 'US', 'made_up_policy'))->auto_assessment)->toBe(LicenseVerdict::Review);
    Bus::assertNotDispatched(DownloadHarvestFile::class);
});

test('the evidence row keeps the statement, an https evidence link and the jurisdiction, and a second assessment updates the same row', function () {
    Bus::fake();
    $record = recordWithRights('Public domain in the USA.', 'US', evidenceUrl: 'javascript:alert(1)');

    app(LicenseGate::class)->assess($record);
    $evidence = LicenseEvidence::query()->sole();
    expect($evidence)->rights_statement->toBe('Public domain in the USA.')->license->toBe('Public domain in the USA.')->evidence_url->toBeNull()->jurisdiction->toBe('US')->decision->toBe('pending')->reviewer->toBeNull();

    $record->update(['payload' => [...$record->payload, 'rights' => ['text' => 'Copyrighted.', 'evidence_url' => 'https://library.example/rights/1', 'jurisdiction' => 'US']]]);
    app(LicenseGate::class)->assess($record->fresh());

    expect(LicenseEvidence::query()->sole())->auto_assessment->toBe(LicenseVerdict::Blocked)->evidence_url->toBe('https://library.example/rights/1');
});

test('RunHarvest never fetches the file of a record the gate sends to review', function () {
    Http::fake();
    $source = HarvestTesting::approvedSource();
    FakeHarvestAdapter::$records = [HarvestTesting::record('1', 'Unclear', rights: null), HarvestTesting::record('2', 'Elsewhere', payload: ['jurisdiction' => 'CA'])];

    (new RunHarvest($source->id))->handle();

    expect(RawRecord::query()->pluck('state')->map->value->unique()->all())->toBe(['needs_review'])
        ->and(HarvestFile::count())->toBe(0);
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'library.example/books/'));
    Http::assertNothingSent();
});
