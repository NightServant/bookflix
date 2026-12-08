<?php

use App\Jobs\FetchContentFile;
use App\Models\ContentSource;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/*
 * The owner's bulk verification of Project Gutenberg and Standard Ebooks files: each is verified as if saved by hand and its download queued to
 * the hosted reader disk. Nothing else is touched, and the command refuses a non-admin or a reader disk on this machine.
 */

beforeEach(function () {
    config()->set('bookflix.reader.disk', 's3');
    Storage::fake('s3');
    Queue::fake();

    $this->admin = User::factory()->admin()->create(['email' => 'owner@example.com']);
});

test('it verifies the waiting gutenberg and standard ebooks files and queues their downloads, and leaves everything else alone', function () {
    $gutenberg = ContentSource::factory()->create(['external_key' => 'gutenberg:84', 'url' => 'https://www.gutenberg.org/cache/epub/84/pg84-images-3.epub', 'license' => 'Public domain in the USA (Project Gutenberg).']);
    $standard = ContentSource::factory()->create(['external_key' => 'standardebooks:jane-austen/emma', 'url' => 'https://standardebooks.org/ebooks/jane-austen/emma/downloads/jane-austen_emma.epub']);
    $noLicence = ContentSource::factory()->create(['external_key' => 'gutenberg:85', 'url' => 'https://www.gutenberg.org/cache/epub/85/pg85-images-3.epub', 'license' => '']);
    $other = ContentSource::factory()->create(['external_key' => 'archive:abc', 'url' => 'https://archive.org/abc.epub']);
    $licensed = ContentSource::factory()->licensed()->create(['external_key' => 'gutenberg:86', 'url' => 'https://www.gutenberg.org/cache/epub/86/pg86-images-3.epub']);
    $earlier = User::factory()->admin()->create();
    $done = ContentSource::factory()->verified($earlier)->create(['external_key' => 'gutenberg:87', 'url' => 'https://www.gutenberg.org/cache/epub/87/pg87-images-3.epub']);

    $this->artisan('reader:clear-public-domain', ['--admin-email' => 'owner@example.com'])
        ->expectsConfirmation('Verify 3 files as owner@example.com, public domain in the United States, and queue their downloads to the s3 disk (about 0 hours)?', 'yes')
        ->expectsOutputToContain("Verified 2 files and queued their downloads. Horizon's downloads queue")
        ->expectsOutputToContain('1 files have no licence text')
        ->assertSuccessful();

    foreach ([$gutenberg, $standard] as $source) {
        $source->refresh();
        expect($source->verified_by)->toBe($this->admin->id)
            ->and($source->verified_at)->not->toBeNull()
            ->and($source->jurisdiction)->toBe('the United States');
    }

    expect($gutenberg->license)->toBe('Public domain in the USA (Project Gutenberg).')
        ->and($noLicence->refresh()->verified_at)->toBeNull()
        ->and($other->refresh()->verified_at)->toBeNull()
        ->and($licensed->refresh()->verified_at)->toBeNull()
        ->and($done->refresh()->verified_by)->toBe($earlier->id);

    Queue::assertPushedOn('downloads', FetchContentFile::class);
    Queue::assertPushed(FetchContentFile::class, 2);
    Queue::assertPushed(FetchContentFile::class, fn (FetchContentFile $job) => in_array($job->contentSourceId, [$gutenberg->id, $standard->id], true));
});

test('answering no verifies nothing', function () {
    $source = ContentSource::factory()->create(['external_key' => 'gutenberg:84', 'url' => 'https://www.gutenberg.org/cache/epub/84/pg84-images-3.epub']);

    $this->artisan('reader:clear-public-domain', ['--admin-email' => 'owner@example.com'])
        ->expectsConfirmation('Verify 1 files as owner@example.com, public domain in the United States, and queue their downloads to the s3 disk (about 0 hours)?', 'no')
        ->assertFailed();

    expect($source->refresh()->verified_at)->toBeNull();
    Queue::assertNothingPushed();
});

test('it refuses anyone but an active admin', function (?string $email) {
    User::factory()->create(['email' => 'reader@example.com']);
    User::factory()->admin()->create(['email' => 'gone@example.com', 'deactivated_at' => now()]);
    $source = ContentSource::factory()->create(['external_key' => 'gutenberg:84', 'url' => 'https://www.gutenberg.org/cache/epub/84/pg84-images-3.epub']);

    $this->artisan('reader:clear-public-domain', $email === null ? [] : ['--admin-email' => $email])
        ->expectsOutputToContain('Give the email address of an active admin')
        ->assertFailed();

    expect($source->refresh()->verified_at)->toBeNull();
})->with([null, 'reader@example.com', 'gone@example.com', 'nobody@example.com']);

test('it refuses while the reader disk is on this machine', function () {
    config()->set('bookflix.reader.disk', 'local');
    $source = ContentSource::factory()->create(['external_key' => 'gutenberg:84', 'url' => 'https://www.gutenberg.org/cache/epub/84/pg84-images-3.epub']);

    $this->artisan('reader:clear-public-domain', ['--admin-email' => 'owner@example.com'])
        ->expectsOutputToContain('Set BOOKFLIX_READER_DISK to the hosted bucket first')
        ->assertFailed();

    expect($source->refresh()->verified_at)->toBeNull();
    Queue::assertNothingPushed();
});
