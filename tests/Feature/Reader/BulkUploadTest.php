<?php

use App\Enums\AccessType;
use App\Models\ContentSource;
use App\Models\Media;
use App\Models\Series;
use App\Models\User;
use Database\Factories\ContentSourceFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

/*
 * The upload page's batch flow (Task 7.8): each file is received on its own (metadata read, story matched when certain), the reader fixes or picks
 * each row's story, confirms once, and Upload adds every row through UploadContentSource; one refused file does not stop the others.
 */

afterEach(fn () => Livewire::flushState());

beforeEach(function () {
    Storage::fake(ContentSource::disk());

    $this->reader = User::factory()->create();
    RateLimiter::clear('reader-upload:'.$this->reader->id);
    $this->book = Media::factory()->novel()->create(['title' => 'The Open Book']);
    $this->page = fn () => Livewire::actingAs($this->reader)->test('pages::library.upload');
    // Sends one file up and lets the page take it, as resources/js/upload.js does.
    $this->receive = fn ($page, string $bytes, string $name) => $page->set('incoming', UploadedFile::fake()->createWithContent($name, $bytes))->call('receive');
});

function bulkPdf(): string
{
    return "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
}

function bulkCbz(?string $comicInfo = null): string
{
    $temp = (string) tempnam(sys_get_temp_dir(), 'bulk');
    $zip = new ZipArchive;
    $zip->open($temp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('01.png', ContentSourceFactory::png(1));
    $zip->addFromString('02.png', ContentSourceFactory::png(2));

    if ($comicInfo !== null) {
        $zip->addFromString('ComicInfo.xml', $comicInfo);
    }

    $zip->close();
    $bytes = (string) file_get_contents($temp);
    unlink($temp);

    return $bytes;
}

/**
 * A series titled `$title` with one story per position, keyed by position.
 *
 * @return array<int, Media>
 */
function bulkSeries(string $title, array $positions): array
{
    $series = Series::factory()->create(['title' => $title]);
    $media = [];

    foreach ($positions as $position) {
        $media[$position] = Media::factory()->create(['title' => "{$title} Volume {$position}"]);
        $series->media()->attach($media[$position]->id, ['position' => $position]);
    }

    return $media;
}

test('a file with a ComicInfo series is matched to its catalog volume and shows the story picked', function () {
    $volumes = bulkSeries('Saga of Lights', [1, 2, 3]);
    $page = ($this->receive)(($this->page)(), bulkCbz('<ComicInfo><Series>Saga of Lights</Series><Volume>2</Volume></ComicInfo>'), 'scan-0042.cbz');

    expect($page->get('rows'))->toHaveCount(1)
        ->and($page->get('rows')[0])->story->toBe($volumes[2]->slug)->status->toBe('queued')->detected->toBe('Saga of Lights, volume 2')
        ->and($page->get('picks'))->toBe([$page->get('rows')[0]['id'] => $volumes[2]->slug]);

    $page->assertSee('scan-0042.cbz')->assertSee('Reads as Saga of Lights, volume 2')->assertSeeHtml('data-upload-row');
});

test('a file that matches nothing is queued with no story and Add is refused until one is chosen', function () {
    $page = ($this->receive)(($this->page)(), bulkPdf(), 'mystery.pdf');
    $id = $page->get('rows')[0]['id'];

    $page->set('own', true)->call('save')->assertSee('Choose the story this file belongs to.');

    expect($page->get('rows')[0])->status->toBe('queued')->error->toBe('Choose the story this file belongs to.')
        ->and(ContentSource::count())->toBe(0);

    $page->call('setRowStory', $id, $this->book->slug)->call('save')->assertSee('Added. Open it from the story or from Your files.');

    expect($page->get('rows')[0])->status->toBe('added')->error->toBeNull()
        ->and(ContentSource::sole())->media_id->toBe($this->book->id)->owner_user_id->toBe($this->reader->id)->access_type->toBe(AccessType::UserOwned)
        ->and($page->get('queued'))->toBe([]);
});

test('picking a story in a row\'s picker sets it, and a story the reader may not see is refused', function () {
    $page = ($this->receive)(($this->page)(), bulkPdf(), 'mystery.pdf');
    $id = $page->get('rows')[0]['id'];

    $page->set("picks.{$id}", $this->book->slug);
    expect($page->get('rows')[0]['story'])->toBe($this->book->slug);

    $mature = matureStory();
    $page->call('setRowStory', $id, $mature->slug);

    expect($page->get('rows')[0])->story->toBe($this->book->slug)->error->toBe('Choose a story from the catalog.');
});

test('the rows and their files cannot be changed from the browser', function () {
    $page = ($this->receive)(($this->page)(), bulkPdf(), 'mystery.pdf');

    expect(fn () => $page->set('rows.0.status', 'added'))->toThrow(CannotUpdateLockedPropertyException::class)
        ->and(fn () => $page->set('rows.0.story', $this->book->slug))->toThrow(CannotUpdateLockedPropertyException::class)
        ->and(fn () => $page->set('queued', []))->toThrow(CannotUpdateLockedPropertyException::class);
});

test('one bad file does not stop the rest of the batch', function () {
    $page = ($this->page)();
    ($this->receive)($page, bulkPdf(), 'first.pdf');
    ($this->receive)($page, epubWith(['META-INF/encryption.xml' => encryptionXml('http://www.w3.org/2001/04/xmlenc#aes128-cbc')]), 'locked.epub');
    ($this->receive)($page, bulkCbz(), 'third.cbz');

    foreach ($page->get('rows') as $row) {
        $page->call('setRowStory', $row['id'], $this->book->slug);
    }

    $page->set('own', true)->call('save')->assertSee('Added 2 files. Open them from their stories or from Your files.');

    $rows = $page->get('rows');

    expect(array_column($rows, 'status'))->toBe(['added', 'error', 'added'])
        ->and($rows[1]['error'])->toBe("This book is copy-protected, so Bookflix can't open it. Add a DRM-free copy instead.")
        ->and(ContentSource::count())->toBe(2)
        ->and($page->get('queued'))->toBe([])
        ->and($page->get('own'))->toBeFalse();
});

test('the quota holds mid-batch: files before the limit are added, the file that would pass it errors, later ones too', function () {
    // About 105 bytes: room for one 69-byte PDF, not two.
    config(['bookflix.reader.upload.quota_mb' => 0.0001]);
    $page = ($this->page)();

    foreach (['a.pdf', 'b.pdf', 'c.pdf'] as $name) {
        ($this->receive)($page, bulkPdf(), $name);
    }

    foreach ($page->get('rows') as $row) {
        $page->call('setRowStory', $row['id'], $this->book->slug);
    }

    $page->set('own', true)->call('save');
    $rows = $page->get('rows');

    expect(array_column($rows, 'status'))->toBe(['added', 'error', 'error'])
        ->and($rows[1]['error'])->toStartWith('This file would take you over your')
        ->and($rows[2]['error'])->toStartWith('This file would take you over your')
        ->and(ContentSource::count())->toBe(1);
});

test('the confirmation of own copy is required once for the batch', function () {
    $page = ($this->page)();
    ($this->receive)($page, bulkPdf(), 'a.pdf');
    ($this->receive)($page, bulkPdf(), 'b.pdf');

    foreach ($page->get('rows') as $row) {
        $page->call('setRowStory', $row['id'], $this->book->slug);
    }

    $page->call('save')->assertHasErrors(['own' => 'accepted'])->assertSee('Confirm that this is your own copy.');

    expect(ContentSource::count())->toBe(0);

    $page->set('own', true)->call('save')->assertHasNoErrors();

    expect(ContentSource::count())->toBe(2);
});

test('Upload with no file says so', function () {
    ($this->page)()->set('own', true)->call('save')->assertHasErrors('file')->assertSee('Choose a file to add.');
});

test('a selection over max_batch is refused', function () {
    config(['bookflix.reader.upload.max_batch' => 2]);
    $page = ($this->page)();

    foreach (['a.pdf', 'b.pdf', 'c.pdf'] as $name) {
        ($this->receive)($page, bulkPdf(), $name);
    }

    $rows = $page->get('rows');

    expect(array_column($rows, 'status'))->toBe(['queued', 'queued', 'error'])
        ->and($rows[2]['error'])->toBe('You can add up to 2 files at a time.')
        ->and($page->get('queued'))->toHaveCount(2);
});

test('a removed row drops its file, and a new selection clears the rows already added', function () {
    $page = ($this->page)();
    ($this->receive)($page, bulkPdf(), 'a.pdf');
    ($this->receive)($page, bulkPdf(), 'b.pdf');
    [$first, $second] = $page->get('rows');

    $page->call('removeRow', $first['id']);

    expect($page->get('rows'))->toHaveCount(1)->and($page->get('queued'))->toHaveKey($second['id'])->not->toHaveKey($first['id']);

    $page->call('setRowStory', $second['id'], $this->book->slug)->set('own', true)->call('save');
    ($this->receive)($page, bulkPdf(), 'c.pdf');

    expect(array_column($page->get('rows'), 'name'))->toBe(['c.pdf']);
});

test('?story= is the story of a file nothing else places, but a certain match wins', function () {
    $volumes = bulkSeries('Saga of Lights', [1]);
    $page = Livewire::withQueryParams(['story' => $this->book->slug])->actingAs($this->reader)->test('pages::library.upload');

    ($this->receive)($page, bulkPdf(), 'mystery.pdf');
    ($this->receive)($page, bulkCbz('<ComicInfo><Series>Saga of Lights</Series><Volume>1</Volume></ComicInfo>'), 'x.cbz');

    expect(array_column($page->get('rows'), 'story'))->toBe([$this->book->slug, $volumes[1]->slug]);
});

test('a hidden story is never matched or offered', function () {
    $mature = matureStory('Velvet Tides');
    $page = ($this->receive)(($this->page)(), bulkPdf(), 'Velvet Tides.pdf');

    expect($page->get('rows')[0]['story'])->toBe('')
        ->and($page->instance()->stories())->not->toHaveKey($mature->slug);
});

test('Your files lists volumes in reading order inside their series', function () {
    $volumes = bulkSeries('Tide Cycle', [1, 2, 3]);
    $loose = Media::factory()->novel()->create(['title' => 'A Loose Novel']);
    $owned = fn (Media $media) => ContentSource::factory()->for($media)->userOwned($this->reader)->ready()->create();

    $owned($volumes[3]);
    $owned($volumes[1]);
    $owned($loose);
    $owned($volumes[2]);

    $groups = ($this->page)()->instance()->groups();

    expect(array_column($groups, 'title'))->toBe(['Tide Cycle', 'Other files'])
        ->and(collect($groups[0]['files'])->map(fn (ContentSource $source) => $source->media->title)->all())->toBe(['Tide Cycle Volume 1', 'Tide Cycle Volume 2', 'Tide Cycle Volume 3'])
        ->and(collect($groups[1]['files'])->map(fn (ContentSource $source) => $source->media->title)->all())->toBe(['A Loose Novel']);

    ($this->page)()->assertSeeInOrder(['Tide Cycle', 'Tide Cycle Volume 1', 'Tide Cycle Volume 2', 'Tide Cycle Volume 3', 'Other files', 'A Loose Novel']);
});

test('Change story moves a file from Your files', function () {
    $source = ContentSource::factory()->for($this->book)->userOwned($this->reader)->ready()->create();
    $other = Media::factory()->novel()->create(['title' => 'The Right Book']);

    ($this->page)()->assertSeeHtml('aria-label="Change story of The Open Book"')->call('rematch', $source->id, $other->slug)->assertHasNoErrors();

    expect($source->fresh()->media_id)->toBe($other->id);

    ($this->page)()->call('rematch', $source->id, 'no-such-story')->assertHasErrors('media');
});

test('the page states the terms and the takedown contact', function () {
    config(['bookflix.legal.contact_email' => 'takedown@example.test']);

    ($this->page)()->assertSee('Only add files you have the right to use.')->assertSeeHtml('mailto:takedown@example.test')
        ->assertSee('This is my own copy, and it has no DRM.');

    config(['bookflix.legal.contact_email' => null]);

    ($this->page)()->assertDontSeeHtml('mailto:')->assertSeeHtml(e(route('legal.terms')));

    expect(file_get_contents(resource_path('views/pages/library/⚡upload.blade.php')))->toContain('{{-- TODO(owner): takedown contact address (BOOKFLIX_LEGAL_CONTACT_EMAIL) --}}');
});

test('the file limits line lists the new formats and the batch size', function () {
    ($this->page)()->assertSee('MOBI up to 100 MB')->assertSee('FB2 up to 50 MB')->assertSee('Up to 25 files at a time')->assertSeeHtml('multiple');
});
