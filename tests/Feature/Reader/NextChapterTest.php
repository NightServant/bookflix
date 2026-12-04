<?php

use App\Enums\AccessType;
use App\Models\ContentSource;
use App\Models\Genre;
use App\Models\Media;
use App\Models\Series;
use App\Models\User;
use App\Reader\NextChapter;
use Illuminate\Support\Facades\Storage;

/*
 * NextChapter (P7-R7): the next volume in series order that this reader can open among the next 25, else the very next one, unreadable, pointing
 * at its story; volumes behind the mature gate are not in the order; the reader's own uploads count for them alone.
 */

beforeEach(function () {
    Storage::fake(ContentSource::disk());

    $this->reader = User::factory()->create();
    $this->series = Series::factory()->create();
    // A volume at `position` (null for none), with a readable hosted file unless `readable` is false.
    $this->volume = function (?int $position, bool $readable = true, ?string $title = null, ?string $label = 'default'): Media {
        $media = Media::factory()->novel()->create(['title' => $title ?? 'Volume '.($position ?? 'X')]);
        $this->series->media()->attach($media, ['position' => $position, 'label' => $label === 'default' ? ($position === null ? null : 'Volume '.$position) : $label]);
        $readable && ContentSource::factory()->for($media)->publicDomain()->verified()->ready()->create();

        return $media;
    };
    $this->next = fn (Media $media, ?User $user = null, ?ContentSource $source = null) => app(NextChapter::class)->for($media, $source, $user ?? $this->reader);
});

test('the next volume follows series order: position, nulls last, then title', function () {
    $loose = ($this->volume)(null, title: 'Aaa Extra');
    $v3 = ($this->volume)(3);
    $v1 = ($this->volume)(1);
    $v2 = ($this->volume)(2);

    expect(($this->next)($v1)->media->id)->toBe($v2->id)
        ->and(($this->next)($v2)->media->id)->toBe($v3->id)
        ->and(($this->next)($v3)->media->id)->toBe($loose->id)
        ->and(($this->next)($loose))->toBeNull();
});

test('a volume the reader cannot open is skipped for the next one they can', function () {
    $v1 = ($this->volume)(1);
    $v2 = ($this->volume)(2);
    ($this->volume)(3, readable: false);
    $v4 = ($this->volume)(4);
    $file = ContentSource::query()->where('media_id', $v4->id)->sole();

    $next = ($this->next)($v2);

    expect($next->media->id)->toBe($v4->id)->and($next->readable)->toBeTrue()
        ->and($next->url)->toBe(route('reader.show', ['slug' => $v4->slug, 'source' => $file->id]))
        ->and(($this->next)($v1)->media->id)->toBe($v2->id);
});

test('when no later volume is openable the immediate next is returned unreadable, pointing at its story', function () {
    $v1 = ($this->volume)(1);
    $v2 = ($this->volume)(2, readable: false);
    ($this->volume)(3, readable: false);

    $next = ($this->next)($v1);

    expect($next->media->id)->toBe($v2->id)->and($next->readable)->toBeFalse()->and($next->url)->toBe(route('stories.show', $v2->slug));
});

test('the reader\'s own upload counts as readable for them only', function () {
    $v1 = ($this->volume)(1);
    $v2 = ($this->volume)(2, readable: false);
    $upload = ContentSource::factory()->for($v2)->verified()->ready()->create(['access_type' => AccessType::UserOwned, 'owner_user_id' => $this->reader->id]);

    $mine = ($this->next)($v1);
    $theirs = ($this->next)($v1, User::factory()->create());

    expect($mine->readable)->toBeTrue()->and($mine->url)->toBe(route('reader.show', ['slug' => $v2->slug, 'source' => $upload->id]))
        ->and($theirs->media->id)->toBe($v2->id)->and($theirs->readable)->toBeFalse();
});

test('the url opens the source the reader will actually get, an upload before a hosted file', function () {
    $v1 = ($this->volume)(1);
    $v2 = ($this->volume)(2);
    $upload = ContentSource::factory()->for($v2)->verified()->ready()->create(['access_type' => AccessType::UserOwned, 'owner_user_id' => $this->reader->id]);

    expect(($this->next)($v1)->url)->toBe(route('reader.show', ['slug' => $v2->slug, 'source' => $upload->id]));
});

test('a mature volume the reader may not see is never the next one', function () {
    $v1 = ($this->volume)(1);
    $mature = ($this->volume)(2, title: 'Erotic Tale');
    $mature->genres()->attach(Genre::factory()->mature()->create());
    $v3 = ($this->volume)(3);

    expect(($this->next)($v1)->media->id)->toBe($v3->id);
});

test('a story in no series has no next', function () {
    expect(($this->next)(Media::factory()->novel()->create()))->toBeNull();
});

test('only the next 25 volumes are looked at', function () {
    $v1 = ($this->volume)(1);

    foreach (range(2, 30) as $n) {
        ($this->volume)($n, readable: $n >= 27);
    }

    $next = ($this->next)($v1);

    // Volumes 2 to 26 are the 25 looked at, and none of them can be opened: volume 2 is offered, unreadable.
    expect($next->media->title)->toBe('Volume 2')->and($next->readable)->toBeFalse();

    $v2 = Media::query()->where('title', 'Volume 2')->sole();
    expect(($this->next)($v2)->media->title)->toBe('Volume 27')->and(($this->next)($v2)->readable)->toBeTrue();
});

test('the label is the series label, else the title', function () {
    $v1 = ($this->volume)(1);
    ($this->volume)(2, title: 'The Second Part', label: null);

    expect(($this->next)($v1)->label)->toBe('The Second Part');

    $this->series->media()->updateExistingPivot(Media::query()->where('title', 'The Second Part')->sole()->id, ['label' => 'Book Two']);

    expect(($this->next)($v1)->label)->toBe('Book Two');
});

test('a reader on their own upload follows the series where they hold other uploads', function () {
    $other = Series::factory()->create(['id' => $this->series->id + 1000]);
    $v1 = ($this->volume)(1);
    ($this->volume)(2);
    $sideStory = Media::factory()->novel()->create(['title' => 'Side Story']);
    $other->media()->attach($v1, ['position' => 1, 'label' => null]);
    $other->media()->attach($sideStory, ['position' => 2, 'label' => null]);
    $mine = ContentSource::factory()->for($v1)->verified()->ready()->create(['access_type' => AccessType::UserOwned, 'owner_user_id' => $this->reader->id]);
    ContentSource::factory()->for($sideStory)->verified()->ready()->create(['access_type' => AccessType::UserOwned, 'owner_user_id' => $this->reader->id]);

    expect(($this->next)($v1)->media->title)->toBe('Volume 2')
        ->and(($this->next)($v1, source: $mine)->media->title)->toBe('Side Story');
});
