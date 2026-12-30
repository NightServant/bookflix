<?php

use App\Actions\Library\AddToLibrary;
use App\Discovery\ContinueReading;
use App\Enums\ReadingStatus;
use App\Library\ReadingPlace;
use App\Models\ContentSource;
use App\Models\LibraryEntry;
use App\Models\Media;
use App\Models\ReadingProgress;
use App\Models\User;
use App\Models\UserFollow;
use App\Platforms\FollowProgress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

afterEach(fn () => Livewire::flushState());

beforeEach(function () {
    Storage::fake(ContentSource::disk());
    config(['bookflix.platforms.tapas.confirmed' => true]);
    $this->user = User::factory()->create();
});

test('each story is labelled by where it is read: a file the reader can open, their own file, or a confirmed platform, and nothing else', function () {
    $user = $this->user;
    $hosted = Media::factory()->create();
    ContentSource::factory()->for($hosted)->publicDomain()->verified()->ready()->create();
    $mine = Media::factory()->create();
    ContentSource::factory()->for($mine)->userOwned($user)->ready()->create();
    ContentSource::factory()->for($mine)->publicDomain()->verified()->ready()->create(); // their own file wins
    $followed = Media::factory()->create();
    UserFollow::factory()->for($user)->for($followed)->create(['platform' => 'tapas']);
    $bare = Media::factory()->create();
    UserFollow::factory()->for($user)->for($bare)->create(['platform' => 'webtoon']); // unconfirmed: no label
    UserFollow::factory()->for($user)->for($hosted)->create(['platform' => 'tapas']); // a hosted file wins over a follow
    $others = Media::factory()->create();
    ContentSource::factory()->for($others)->userOwned(User::factory()->create())->ready()->create(); // someone else's file and follow
    UserFollow::factory()->for($others)->create(['platform' => 'tapas']);
    $unread = Media::factory()->create();
    ContentSource::factory()->for($unread)->publicDomain()->ready()->create(); // not verified
    ContentSource::factory()->for($unread)->licensed()->externalLink()->verified()->create(); // a link out is not a file

    $stories = collect([$hosted, $mine, $followed, $bare, $others, $unread]);

    DB::enableQueryLog();
    $labels = ReadingPlace::labels($user, $stories);

    expect($labels)->toBe([$hosted->id => 'Reads in Bookflix', $mine->id => 'Your file', $followed->id => 'On Tapas'])
        ->and(count(DB::getQueryLog()))->toBeLessThanOrEqual(3)
        ->and(ReadingPlace::labels($user, collect()))->toBe([]);
});

test('a file on a story behind the mature gate gets no label, until the reader opts in', function () {
    $gated = matureStory('Behind the Gate');
    ContentSource::factory()->for($gated)->publicDomain()->verified()->ready()->create();

    expect(ReadingPlace::labels($this->user, collect([$gated])))->toBe([])
        ->and(ReadingPlace::labels(User::factory()->showsMature()->create(), collect([$gated])))->toBe([$gated->id => 'Reads in Bookflix']);
});

test('Library shows the label under each tile and in each row, and Continue Reading carries it to Home', function () {
    $media = Media::factory()->create(['title' => 'Followed Tale']);
    UserFollow::factory()->for($this->user)->for($media)->create(['platform' => 'tapas']);
    app(AddToLibrary::class)->handle($this->user, $media, ReadingStatus::Reading);

    Livewire::actingAs($this->user)->test('pages::library.index')->assertSee('Followed Tale')->assertSee('On Tapas')
        ->set('view', 'list')->assertSee('On Tapas');

    expect(app(ContinueReading::class)->shelf($this->user)?->items->first()->getAttribute('reading_place'))->toBe('On Tapas');

    $this->actingAs($this->user)->get(route('home'))->assertOk()->assertSee('On Tapas');
});

test('an unconfirmed platform is named nowhere in the library or on Home', function () {
    $media = Media::factory()->create(['title' => 'Followed Tale']);
    UserFollow::factory()->for($this->user)->for($media)->create(['platform' => 'webtoon']);
    app(AddToLibrary::class)->handle($this->user, $media, ReadingStatus::Reading);

    Livewire::actingAs($this->user)->test('pages::library.index')->assertSee('Followed Tale')->assertDontSee('Webtoon');
    $this->actingAs($this->user)->get(route('home'))->assertOk()->assertSee('Followed Tale')->assertDontSee('Webtoon');
});

test('Continue Reading puts a followed series the reader just read first, and one with no progress anywhere last', function () {
    [$hosted, $followed, $idle] = Media::factory()->count(3)->create()->all();

    foreach ([$hosted, $followed, $idle] as $story) {
        LibraryEntry::factory()->for($this->user)->for($story)->status(ReadingStatus::Reading)->create(['updated_at' => now()->subDays(9)]);
    }

    ReadingProgress::factory()->create(['user_id' => $this->user->id, 'media_id' => $hosted->id, 'last_read_at' => now()->subDay()]);
    $follow = UserFollow::factory()->for($this->user)->for($followed)->create(['platform' => 'tapas', 'last_episode_read' => 3]);
    $order = fn (): array => app(ContinueReading::class)->shelf($this->user)->items->pluck('id')->all();

    expect($order())->toBe([$hosted->id, $followed->id, $idle->id]);

    app(FollowProgress::class)->opened($follow);
    app(FollowProgress::class)->answer($follow, true);

    expect($order())->toBe([$followed->id, $hosted->id, $idle->id]);
});
