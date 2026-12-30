<?php

use App\Models\Media;
use App\Models\PlatformLink;
use App\Models\User;
use App\Models\UserFollow;
use App\Notifications\NewEpisodeAvailable;
use Livewire\Livewire;

afterEach(fn () => Livewire::flushState());

beforeEach(function () {
    config(['bookflix.platforms.webtoon.confirmed' => true, 'bookflix.platforms.webtoon.url_patterns' => ['example.com']]);
    $this->media = Media::factory()->create(['title' => 'Tower Tale']);
    $this->link = PlatformLink::factory()->for($this->media)->create(['platform' => 'webtoon', 'series_url' => 'https://example.com/s', 'episode_url_template' => 'https://example.com/s/{episode}']);
    $this->user = User::factory()->create();
    $this->follow = UserFollow::factory()->for($this->user)->for($this->media)->create(['platform' => 'webtoon', 'last_episode_read' => 11]);
});

test('the notification is stored for in-app display and carries the episode and the story', function () {
    $this->user->notify(new NewEpisodeAvailable($this->link, 12));

    expect($this->user->notifications()->first()->data)->toMatchArray(['media_id' => $this->media->id, 'media_title' => 'Tower Tale', 'episode' => 12, 'platform' => 'webtoon', 'platform_name' => 'Webtoon']);
});

test('email goes only to verified readers who opted in, and its button goes to Bookflix, not to the platform', function () {
    $on = User::factory()->create();
    $on->profile()->updateOrCreate([], ['email_new_episodes' => true]);
    $unverified = User::factory()->unverified()->create();
    $unverified->profile()->updateOrCreate([], ['email_new_episodes' => true]);
    $notice = new NewEpisodeAvailable($this->link, 12);

    expect($notice->via($this->user))->toBe(['database'])
        ->and($notice->via($on))->toBe(['database', 'mail'])
        ->and($notice->via($unverified))->toBe(['database']);

    $mail = $notice->toMail($on);

    expect($mail->subject)->toBe('New episode: Tower Tale, Episode 12')
        ->and($mail->actionUrl)->toBe(route('stories.show', $this->media->slug))
        ->and((string) $mail->render())->not->toContain('example.com/s')->toContain('Settings');
});

test('the Library lists unread new-episode notices, the newest of each series, and marks them read', function () {
    $this->user->notify(new NewEpisodeAvailable($this->link, 11));
    $this->travel(1)->minutes();
    $this->user->notify(new NewEpisodeAvailable($this->link, 12));

    Livewire::actingAs($this->user)->test('pages::library.index')
        ->assertSee('Episode 12 of Tower Tale is out.')->assertDontSee('Episode 11 of')
        ->assertSee('Continue on Webtoon, Episode 12')->assertSeeHtml('href="https://example.com/s/12"')
        ->call('markEpisodeNoticesRead')
        ->assertDontSee('Episode 12 of');

    expect($this->user->unreadNotifications()->count())->toBe(0)->and($this->user->notifications()->count())->toBe(2);
});

test('opening a notice\'s episode records it for the return prompt and reads the notice, for the reader\'s own follow only', function () {
    $this->user->notify(new NewEpisodeAvailable($this->link, 12));
    $other = UserFollow::factory()->for($this->media)->create(['platform' => 'webtoon']);

    Livewire::actingAs($this->user)->test('pages::library.index')->call('openedNotice', $this->follow->id);

    expect($this->follow->fresh()->opened_episode)->toBe(12)->and($this->user->unreadNotifications()->count())->toBe(0);

    Livewire::actingAs($this->user)->test('pages::library.index')->call('openedNotice', $other->id)->assertNotFound();
    expect($other->fresh()->opened_episode)->toBeNull();
});

test('a notice is not shown for a platform no longer confirmed, a series no longer followed, or a story now hidden', function (Closure $change) {
    $this->user->notify(new NewEpisodeAvailable($this->link, 12));
    Livewire::actingAs($this->user)->test('pages::library.index')->assertSee('is out.');
    $change($this);

    Livewire::actingAs($this->user)->test('pages::library.index')->assertDontSee('is out.');
})->with([
    'unconfirmed' => [fn () => config(['bookflix.platforms.webtoon.confirmed' => false])],
    'unfollowed' => [fn ($test) => $test->follow->delete()],
    'hidden' => [fn ($test) => $test->media->update(['age_rating' => 'adult'])],
]);

test('the email switch is off by default and saves the moment it changes', function () {
    Livewire::actingAs($this->user)->test('pages::settings.privacy')
        ->assertSet('emailNewEpisodes', false)
        ->assertSee('Email me about new episodes')
        ->set('emailNewEpisodes', true)->assertSee('Saved.');

    expect($this->user->profile->fresh()->email_new_episodes)->toBeTrue();
});
