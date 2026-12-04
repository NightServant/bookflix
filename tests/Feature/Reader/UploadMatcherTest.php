<?php

use App\Models\Media;
use App\Models\Series;
use App\Models\User;
use App\Reader\Uploads\UploadMatcher;
use App\Reader\Uploads\UploadMetadata;

/*
 * Matching an upload to the catalog (Task 7.7, P7-R5): only a certain match counts; anything ambiguous matches nothing and the reader picks.
 */

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->match = fn (UploadMetadata $metadata, ?User $user = null) => app(UploadMatcher::class)->match($metadata, $user ?? $this->user);
});

function uploadMeta(?string $series = null, ?string $volume = null, ?string $chapter = null, ?string $title = null): UploadMetadata
{
    return new UploadMetadata($series, $volume, $chapter, $title, []);
}

/**
 * A series titled `$title` with one story at each position.
 *
 * @return array<int, Media> keyed by position
 */
function seriesOf(string $title, array $positions): array
{
    $series = Series::factory()->create(['title' => $title]);
    $media = [];

    foreach ($positions as $position) {
        $media[$position] = Media::factory()->create(['title' => "{$title} {$position}"]);
        $series->media()->attach($media[$position]->id, ['position' => $position]);
    }

    return $media;
}

test('series plus volume matches the catalog volume at that position, whatever the case', function () {
    $volumes = seriesOf('Tide Cycle', [1, 2, 3]);

    expect(($this->match)(uploadMeta('tide cycle', '2'))?->id)->toBe($volumes[2]->id)
        ->and(($this->match)(uploadMeta('TIDE CYCLE', '3', '14'))?->id)->toBe($volumes[3]->id);
});

test('a decimal volume matches a decimal position', function () {
    $series = Series::factory()->create(['title' => 'Tide Cycle']);
    $special = Media::factory()->create();
    $series->media()->attach($special->id, ['position' => 2.5]);

    expect(($this->match)(uploadMeta('Tide Cycle', '2.5'))?->id)->toBe($special->id);
});

test('chapter is used when there is no volume', function () {
    $chapters = seriesOf('Night Shift', [11, 12]);

    expect(($this->match)(uploadMeta('Night Shift', chapter: '12'))?->id)->toBe($chapters[12]->id);
});

test('no story at that position matches nothing, even when a story has the series title', function () {
    seriesOf('Tide Cycle', [1]);
    Media::factory()->create(['title' => 'Tide Cycle']);

    expect(($this->match)(uploadMeta('Tide Cycle', '9')))->toBeNull();
});

test('two series with the same title are ambiguous and match nothing', function () {
    seriesOf('Tide Cycle', [1]);
    seriesOf('Tide Cycle', [1]);

    expect(($this->match)(uploadMeta('Tide Cycle', '1')))->toBeNull();
});

test('a series name no series has falls back to the one story with that title', function () {
    $dune = Media::factory()->create(['title' => 'Dune']);

    expect(($this->match)(uploadMeta('Dune', '1'))?->id)->toBe($dune->id);
});

test('a title alone matches only one exact, case-insensitive title', function () {
    $book = Media::factory()->create(['title' => 'The Open Book']);
    Media::factory()->create(['title' => 'The Open Book, Part Two']);

    expect(($this->match)(uploadMeta(title: 'the open book'))?->id)->toBe($book->id);

    Media::factory()->create(['title' => 'The Open Book']);

    expect(($this->match)(uploadMeta(title: 'The Open Book')))->toBeNull();
});

test('LIKE wildcards in a title are plain characters', function () {
    Media::factory()->create(['title' => 'The Open Book']);

    expect(($this->match)(uploadMeta(title: 'The Open %')))->toBeNull()
        ->and(($this->match)(uploadMeta(title: 'The_Open_Book')))->toBeNull();
});

test('a story the reader may not see never matches', function () {
    $mature = matureStory('Velvet Tides');
    $series = Series::factory()->create(['title' => 'Velvet Series']);
    $series->media()->attach($mature->id, ['position' => 1]);

    expect(($this->match)(uploadMeta(title: 'Velvet Tides')))->toBeNull()
        ->and(($this->match)(uploadMeta('Velvet Series', '1')))->toBeNull();
});

test('a deleted story never matches', function () {
    Media::factory()->create(['title' => 'Gone Book'])->delete();

    expect(($this->match)(uploadMeta(title: 'Gone Book')))->toBeNull();
});

test('nothing known matches nothing', function () {
    Media::factory()->create();

    expect(($this->match)(new UploadMetadata(null, null, null, null, [])))->toBeNull();
});
