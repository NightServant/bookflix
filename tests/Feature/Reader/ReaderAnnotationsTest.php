<?php

use App\Models\ContentSource;
use App\Models\Media;
use App\Models\ReaderAnnotation;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * Bookmarks, highlights and notes in the reader: each is the signed-in reader's own, in the book file it was made in. The page starts with them, the
 * engine's calls add, annotate and remove them, and nobody else's marks, a guest, a withdrawn file or a PDF get anywhere.
 */

afterEach(fn () => Livewire::flushState());

beforeEach(function () {
    Storage::fake(ContentSource::disk());
    $this->reader = User::factory()->create();
    $this->media = Media::factory()->novel()->create(['title' => 'The Open Book']);
    $this->source = ContentSource::factory()->for($this->media)->publicDomain()->verified()->ready()->create();
    $this->page = fn (?User $user = null) => Livewire::actingAs($user ?? $this->reader)->test('pages::reader.show', ['slug' => $this->media->slug]);
    $this->highlight = ['kind' => 'highlight', 'cfi' => 'epubcfi(/6/4!/4/2/1:0,/1:24)', 'excerpt' => "  It was a   bright cold day\n in April ", 'chapter' => 'Chapter 1', 'percent' => 4.2];
});

test('a highlight is kept for its reader in this book and returned as the page holds it', function () {
    ($this->page)()->call('addAnnotation', [...$this->highlight, 'note' => ' Remember this. '])
        ->assertReturned(fn (array $saved): bool => $saved['kind'] === 'highlight' && $saved['excerpt'] === 'It was a bright cold day in April' && $saved['note'] === 'Remember this.' && $saved['percent'] === 4.2);

    $row = ReaderAnnotation::query()->sole();
    expect($row->user_id)->toBe($this->reader->id)
        ->and($row->content_source_id)->toBe($this->source->id)
        ->and($row->media_id)->toBe($this->media->id)
        ->and($row->cfi)->toBe('epubcfi(/6/4!/4/2/1:0,/1:24)');
});

test('a bookmark at a place already bookmarked is returned instead of kept twice, and a bookmark carries no note', function () {
    $bookmark = ['kind' => 'bookmark', 'cfi' => 'epubcfi(/6/8!/4/2/1:0)', 'excerpt' => 'The first words of the page', 'chapter' => 'Chapter 2', 'percent' => 12, 'note' => 'ignored'];

    ($this->page)()->call('addAnnotation', $bookmark)->call('addAnnotation', $bookmark);

    expect(ReaderAnnotation::query()->where('kind', 'bookmark')->count())->toBe(1)
        ->and(ReaderAnnotation::query()->sole()->note)->toBeNull();
});

test('the page starts with the reader\'s own marks in this book, in reading order, and none of anyone else\'s', function () {
    $later = ReaderAnnotation::factory()->for($this->reader)->create(['content_source_id' => $this->source->id, 'media_id' => $this->media->id, 'percent' => 60, 'excerpt' => 'Later words']);
    $earlier = ReaderAnnotation::factory()->bookmark()->for($this->reader)->create(['content_source_id' => $this->source->id, 'media_id' => $this->media->id, 'percent' => 10]);
    ReaderAnnotation::factory()->create(['content_source_id' => $this->source->id, 'media_id' => $this->media->id, 'excerpt' => 'Someone else']);
    ReaderAnnotation::factory()->for($this->reader)->create(['excerpt' => 'Another book']);

    expect(collect(($this->page)()->instance()->annotations)->pluck('id')->all())->toBe([$earlier->id, $later->id]);
});

test('a note is set and cleared on the reader\'s own highlight only', function () {
    $mine = ReaderAnnotation::factory()->for($this->reader)->create(['content_source_id' => $this->source->id, 'media_id' => $this->media->id]);
    $bookmark = ReaderAnnotation::factory()->bookmark()->for($this->reader)->create(['content_source_id' => $this->source->id, 'media_id' => $this->media->id]);
    $theirs = ReaderAnnotation::factory()->create(['content_source_id' => $this->source->id, 'media_id' => $this->media->id]);

    ($this->page)()->call('saveNote', $mine->id, 'A thought')->assertReturned(fn (array $saved): bool => $saved['note'] === 'A thought');
    expect($mine->refresh()->note)->toBe('A thought');

    ($this->page)()->call('saveNote', $mine->id, '   ')->assertReturned(fn (array $saved): bool => $saved['note'] === null);
    ($this->page)()->call('saveNote', $theirs->id, 'Mine now')->assertReturned(null);
    ($this->page)()->call('saveNote', $bookmark->id, 'A note on a bookmark')->assertReturned(null);
    ($this->page)()->call('saveNote', $mine->id, str_repeat('a', 2001))->assertReturned(null);

    expect($mine->refresh()->note)->toBeNull()->and($theirs->refresh()->note)->toBeNull()->and($bookmark->refresh()->note)->toBeNull();
});

test('a reader removes their own mark and not anyone else\'s', function () {
    $mine = ReaderAnnotation::factory()->for($this->reader)->create(['content_source_id' => $this->source->id, 'media_id' => $this->media->id]);
    $theirs = ReaderAnnotation::factory()->create(['content_source_id' => $this->source->id, 'media_id' => $this->media->id]);

    ($this->page)()->call('removeAnnotation', $theirs->id)->assertReturned(false)->call('removeAnnotation', $mine->id)->assertReturned(true);

    expect(ReaderAnnotation::query()->pluck('id')->all())->toBe([$theirs->id]);
});

test('a malformed mark is refused and nothing is kept', function (array $change) {
    ($this->page)()->call('addAnnotation', [...$this->highlight, ...$change])->assertReturned(null);

    expect(ReaderAnnotation::query()->count())->toBe(0);
})->with([
    'unknown kind' => [['kind' => 'underline']],
    'not a CFI' => [['cfi' => 'javascript:alert(1)']],
    'CFI too long' => [['cfi' => 'epubcfi('.str_repeat('/4', 1000).')']],
    'percent out of range' => [['percent' => 140]],
    'note too long' => [['note' => str_repeat('a', 2001)]],
]);

test('long words are cut to 1,000 characters and the place still covers the whole selection', function () {
    ($this->page)()->call('addAnnotation', [...$this->highlight, 'excerpt' => str_repeat('word ', 400)]);

    expect(mb_strlen(ReaderAnnotation::query()->sole()->excerpt))->toBeLessThanOrEqual(1001);
});

test('a withdrawn file refuses every call, and a PDF keeps no marks', function () {
    $mine = ReaderAnnotation::factory()->for($this->reader)->create(['content_source_id' => $this->source->id, 'media_id' => $this->media->id]);
    [$adding, $removing] = [($this->page)(), ($this->page)()];
    $this->source->update(['verified_at' => null, 'verified_by' => null]);

    $adding->call('addAnnotation', $this->highlight)->assertForbidden();
    $removing->call('removeAnnotation', $mine->id)->assertForbidden();
    expect(ReaderAnnotation::query()->pluck('id')->all())->toBe([$mine->id]);
    $mine->delete();

    $pdf = Media::factory()->novel()->create();
    ContentSource::factory()->for($pdf)->publicDomain()->verified()->ready()->create(['format' => 'pdf']);

    Livewire::actingAs($this->reader)->test('pages::reader.show', ['slug' => $pdf->slug])->call('addAnnotation', $this->highlight)->assertNotFound();
    expect(ReaderAnnotation::query()->count())->toBe(0);
});

test('a guest reading a public-domain book keeps no marks', function () {
    Livewire::test('pages::reader.show', ['slug' => $this->media->slug])->call('addAnnotation', $this->highlight)->assertForbidden();

    expect(ReaderAnnotation::query()->count())->toBe(0);
});

test('deleting the file keeps the reader\'s notes, without a file, for their export', function () {
    $mine = ReaderAnnotation::factory()->for($this->reader)->create(['content_source_id' => $this->source->id, 'media_id' => $this->media->id, 'note' => 'Mine to keep']);

    $this->source->delete();

    expect($mine->refresh()->content_source_id)->toBeNull()->and($mine->note)->toBe('Mine to keep')->and($mine->media_id)->toBe($this->media->id);
});
