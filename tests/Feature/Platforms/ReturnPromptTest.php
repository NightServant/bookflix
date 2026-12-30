<?php

use App\Enums\ReadingStatus;
use App\Models\LibraryEntry;
use App\Models\Media;
use App\Models\PlatformLink;
use App\Models\User;
use App\Models\UserFollow;
use App\Platforms\FollowProgress;
use Livewire\Livewire;

/*
 * The question after a reader opens an episode elsewhere (P9-R5): asked once, on a later load or when the tab is looked at again, never in the answer to
 * the click itself, and only about the reader's own follow.
 */

afterEach(fn () => Livewire::flushState());

beforeEach(function () {
    config(['bookflix.platforms.webtoon.confirmed' => true, 'bookflix.platforms.webtoon.url_patterns' => ['example.com']]);

    $this->user = User::factory()->create();
    $this->media = Media::factory()->create(['title' => 'Harbour Lights']);
    PlatformLink::factory()->for($this->media)->create(['platform' => 'webtoon', 'series_url' => 'https://example.com/s', 'episode_url_template' => 'https://example.com/s/ep/{episode}']);
    $this->follow = UserFollow::factory()->for($this->user)->for($this->media)->create(['platform' => 'webtoon', 'last_episode_read' => 42]);
    $this->component = fn () => Livewire::actingAs($this->user)->test('platform-follow', ['media' => $this->media]);
});

test('clicking the link records the open but does not show the prompt in that same response', function () {
    ($this->component)()->call('opened', 'webtoon')->assertDontSee('Did you finish Episode 43?');

    expect($this->follow->fresh()->opened_episode)->toBe(43)
        ->and($this->follow->fresh()->opened_at)->not->toBeNull();
});

test('the prompt shows on a later load of the story page and of the Library, and names the episode', function () {
    app(FollowProgress::class)->opened($this->follow);

    Livewire::actingAs($this->user)->test('pages::stories.show', ['slug' => $this->media->slug])->assertSee('Did you finish Episode 43?');
    Livewire::actingAs($this->user)->test('pages::library.index')->assertSee('Did you finish Episode 43?')->assertSee('Harbour Lights on Webtoon');
});

test('the same tab asks when it is refreshed after the click', function () {
    ($this->component)()->call('opened', 'webtoon')->assertDontSee('Did you finish')->call('$refresh')->assertSee('Did you finish Episode 43?');
});

test('one tap on Yes sets the progress to the opened episode and the prompt is gone for good', function () {
    app(FollowProgress::class)->opened($this->follow);

    ($this->component)()->call('answer', $this->follow->id, true)->assertDontSee('Did you finish Episode 43?')->assertSee('Continue on Webtoon, Episode 44');

    $follow = $this->follow->fresh();
    expect($follow->last_episode_read)->toBe(43)->and($follow->opened_episode)->toBeNull()->and($follow->opened_at)->toBeNull();

    Livewire::actingAs($this->user)->test('pages::stories.show', ['slug' => $this->media->slug])->assertDontSee('Did you finish');

    // A second tap on a stale page has nothing left to answer.
    ($this->component)()->call('answer', $this->follow->id, true);
    expect($this->follow->fresh()->last_episode_read)->toBe(43);
});

test('Not yet clears the prompt and leaves progress alone; progress never goes backwards', function () {
    app(FollowProgress::class)->opened($this->follow);
    ($this->component)()->call('answer', $this->follow->id, false)->assertDontSee('Did you finish');
    expect($this->follow->fresh()->last_episode_read)->toBe(42)->and($this->follow->fresh()->opened_at)->toBeNull();

    $this->follow->update(['last_episode_read' => 50, 'opened_episode' => 43, 'opened_at' => now()]);
    app(FollowProgress::class)->answer($this->follow->fresh(), true);
    expect($this->follow->fresh()->last_episode_read)->toBe(50);
});

test('finishing an episode picks the story up again in the library, and a story taken out of it stays out', function () {
    $entry = LibraryEntry::factory()->for($this->user)->for($this->media)->status(ReadingStatus::Paused)->create(['updated_at' => now()->subWeek()]);
    app(FollowProgress::class)->opened($this->follow);
    app(FollowProgress::class)->answer($this->follow, true);

    expect($entry->fresh()->status)->toBe(ReadingStatus::Reading)->and($entry->fresh()->updated_at->isToday())->toBeTrue();

    $entry->update(['status' => ReadingStatus::Completed]);
    LibraryEntry::query()->update(['updated_at' => now()->subWeek()]);
    app(FollowProgress::class)->opened($this->follow);
    app(FollowProgress::class)->answer($this->follow, true);

    expect($entry->fresh()->status)->toBe(ReadingStatus::Completed)->and($entry->fresh()->updated_at->isToday())->toBeTrue();

    $entry->delete();
    app(FollowProgress::class)->opened($this->follow);
    app(FollowProgress::class)->answer($this->follow, true);

    expect(LibraryEntry::count())->toBe(0);
});

test('the reader can set the episode by hand, within range', function () {
    ($this->component)()->call('setEpisode', $this->follow->id, 12)->assertHasNoErrors()->assertSee('Continue on Webtoon, Episode 13');
    expect($this->follow->fresh()->last_episode_read)->toBe(12);

    ($this->component)()->call('setEpisode', $this->follow->id, -1)->assertHasErrors()->assertSee('The episode must be a whole number from 0 to 100000.');
    ($this->component)()->call('setEpisode', $this->follow->id, 100001)->assertHasErrors();
    expect($this->follow->fresh()->last_episode_read)->toBe(12);
});

test('setting the opened episode by hand answers the question', function () {
    app(FollowProgress::class)->opened($this->follow);
    ($this->component)()->call('setEpisode', $this->follow->id, 40)->assertSee('Did you finish Episode 43?');
    ($this->component)()->call('setEpisode', $this->follow->id, 43)->assertDontSee('Did you finish');
});

test('another reader\'s follow id changes nothing and answers 404', function () {
    $other = UserFollow::factory()->for(User::factory()->create())->for($this->media)->create(['platform' => 'webtoon', 'last_episode_read' => 5, 'opened_episode' => 6, 'opened_at' => now()]);

    ($this->component)()->assertDontSee('Did you finish Episode 6?');
    ($this->component)()->call('answer', $other->id, true)->assertNotFound();
    ($this->component)()->call('setEpisode', $other->id, 99)->assertNotFound();

    expect($other->fresh()->last_episode_read)->toBe(5)->and($other->fresh()->opened_episode)->toBe(6);
});

test('nothing is asked about a platform that is no longer confirmed, or a story the reader may not see', function () {
    app(FollowProgress::class)->opened($this->follow);
    $gated = matureStory('Behind the Gate');
    UserFollow::factory()->for($this->user)->for($gated)->create(['opened_episode' => 7, 'opened_at' => now()]);
    $library = fn () => Livewire::actingAs($this->user)->test('pages::library.index');

    $library()->assertSee('Did you finish Episode 43?')->assertDontSee('Behind the Gate')->assertDontSee('Episode 7');

    config(['bookflix.platforms.webtoon.confirmed' => false]);

    $library()->assertDontSee('Did you finish');
});
