<?php

use App\Enums\ReadingStatus;
use App\Models\LibraryEntry;
use App\Models\Media;
use App\Models\PlatformLink;
use App\Models\User;
use App\Models\UserFollow;
use Livewire\Livewire;

afterEach(fn () => Livewire::flushState());

beforeEach(function () {
    config(['bookflix.platforms.webtoon.confirmed' => true, 'bookflix.platforms.webtoon.url_patterns' => ['example.com']]);

    $this->user = User::factory()->create();
    $this->media = Media::factory()->create();
    $this->link = PlatformLink::factory()->for($this->media)->create(['platform' => 'webtoon', 'series_url' => 'https://example.com/s', 'episode_url_template' => 'https://example.com/s/ep/{episode}']);
    $this->component = fn (?User $user = null) => Livewire::actingAs($user ?? $this->user)->test('platform-follow', ['media' => $this->media]);
});

test('following stores a follow, puts the story in the library as Reading, and is idempotent', function () {
    ($this->component)()->assertSee('Follow on Webtoon')->call('follow', 'webtoon')->call('follow', 'webtoon')->assertSee('Continue on Webtoon, Episode 1');

    expect(UserFollow::where('user_id', $this->user->id)->count())->toBe(1)
        ->and(LibraryEntry::where('user_id', $this->user->id)->value('status'))->toBe(ReadingStatus::Reading);
});

test('the continue link names the platform and the next episode and opens the episode url', function () {
    UserFollow::factory()->for($this->user)->for($this->media)->create(['platform' => 'webtoon', 'last_episode_read' => 42]);

    ($this->component)()->assertSee('Continue on Webtoon, Episode 43')
        ->assertSee('href="https://example.com/s/ep/43"', false)
        ->assertSee('target="_blank"', false)
        ->assertSee('rel="noopener noreferrer"', false)
        ->assertDontSee('so this opens the series page');
});

test('with no episode template, or one that leads off the platform, the link goes to the series page and says so', function (?string $template) {
    $this->link->update(['episode_url_template' => $template]);
    UserFollow::factory()->for($this->user)->for($this->media)->create(['platform' => 'webtoon', 'last_episode_read' => 42]);

    ($this->component)()->assertSee('href="https://example.com/s"', false)
        ->assertSee('This platform has no direct episode link, so this opens the series page.')
        ->assertDontSee('evil.example');
})->with(['none' => [null], 'another host' => ['https://evil.example/{episode}'], 'the episode in the host' => ['https://{episode}.evil.example/example.com']]);

test('an unconfirmed or unknown platform cannot be followed, nor one the story is not on', function () {
    config(['bookflix.platforms.webtoon.confirmed' => false, 'bookflix.platforms.tapas.confirmed' => true]);

    foreach (['webtoon', 'not-a-platform', 'tapas'] as $platform) {
        ($this->component)()->call('follow', $platform)->assertOk();
    }

    expect(UserFollow::count())->toBe(0)->and(LibraryEntry::count())->toBe(0);
});

test('unfollowing drops the follow and keeps the story in the library', function () {
    ($this->component)()->call('follow', 'webtoon')->call('unfollow', 'webtoon')->assertSee('Follow on Webtoon')->assertDontSee('Continue on');

    expect(UserFollow::count())->toBe(0)->and(LibraryEntry::count())->toBe(1);
});

test('a reader turns the new-episode notice for a series off and on, for their own follow only', function () {
    $mine = UserFollow::factory()->for($this->user)->for($this->media)->create();
    $other = UserFollow::factory()->for($this->media)->create();

    ($this->component)()->call('toggleNotify', 'webtoon');
    expect($mine->fresh()->notify)->toBeFalse()->and($other->fresh()->notify)->toBeTrue();

    ($this->component)()->call('toggleNotify', 'webtoon');
    expect($mine->fresh()->notify)->toBeTrue();
});

test('only a verified reader who may see the story can act', function () {
    ($this->component)(User::factory()->admin()->create())->call('follow', 'webtoon')->assertForbidden();
    ($this->component)(User::factory()->unverified()->create())->call('follow', 'webtoon')->assertForbidden();

    $component = ($this->component)();
    $this->media->delete();
    $component->call('follow', 'webtoon')->assertNotFound();

    expect(UserFollow::count())->toBe(0);
});

test('a guest gets nothing, and a forged call from one is refused', function () {
    Livewire::test('platform-follow', ['media' => $this->media])->assertDontSee('Webtoon')->call('follow', 'webtoon')->assertForbidden();

    expect(UserFollow::count())->toBe(0);
});
