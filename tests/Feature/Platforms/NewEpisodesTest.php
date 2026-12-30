<?php

use App\Catalog\Providers\ProviderUnavailable;
use App\Catalog\Providers\RateLimitedByProvider;
use App\Enums\AccessType;
use App\Models\ContentSource;
use App\Models\ExternalSource;
use App\Models\Media;
use App\Models\MediaExternalId;
use App\Models\PlatformLink;
use App\Models\User;
use App\Models\UserFollow;
use App\Notifications\NewEpisodeAvailable;
use App\Platforms\NewEpisodes;
use App\Platforms\Releases\ReleaseSource;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;

/**
 * Answer every question about a latest episode with `$latest`: a number, nothing, or a failure. No provider is asked.
 */
function fakeReleases(int|Throwable|null $latest): object
{
    $source = new class($latest) implements ReleaseSource
    {
        public int $asked = 0;

        public function __construct(private readonly int|Throwable|null $latest) {}

        public function latestEpisode(PlatformLink $link): ?int
        {
            $this->asked++;

            return $this->latest instanceof Throwable ? throw $this->latest : $this->latest;
        }
    };

    app()->when(NewEpisodes::class)->needs(ReleaseSource::class)->give(fn (): array => [$source]);

    return $source;
}

beforeEach(function () {
    Http::preventStrayRequests();
    Notification::fake();
    Sleep::fake();
    config(['bookflix.platforms.webtoon.confirmed' => true, 'bookflix.platforms.webtoon.url_patterns' => ['example.com']]);

    $this->media = Media::factory()->create();
    $this->link = PlatformLink::factory()->for($this->media)->create(['platform' => 'webtoon', 'series_url' => 'https://example.com/s', 'latest_episode' => 10]);
    $this->user = User::factory()->create();
    $this->follow = UserFollow::factory()->for($this->user)->for($this->media)->create(['platform' => 'webtoon', 'last_episode_read' => 9, 'notify' => true]);
});

test('a higher latest episode notifies each follower who has notify on, once', function () {
    $off = UserFollow::factory()->for($this->media)->create(['platform' => 'webtoon', 'notify' => false, 'last_episode_read' => 1]);
    $elsewhere = UserFollow::factory()->for($this->media)->create(['platform' => 'tapas', 'notify' => true, 'last_episode_read' => 1]);
    fakeReleases(12);

    expect(app(NewEpisodes::class)->check())->toBe(1);
    Notification::assertSentTo($this->user, NewEpisodeAvailable::class, fn (NewEpisodeAvailable $notice): bool => $notice->episode === 12 && $notice->link->is($this->link));
    Notification::assertNotSentTo([$off->user, $elsewhere->user], NewEpisodeAvailable::class);
    expect($this->link->fresh()->latest_episode)->toBe(12)->and($this->link->fresh()->latest_episode_checked_at)->not->toBeNull();

    expect(app(NewEpisodes::class)->check())->toBe(0); // the same latest: nothing more
    Notification::assertSentToTimes($this->user, NewEpisodeAvailable::class, 1);
});

test('the first sighting only records the number, and a reader already caught up is not told', function () {
    $this->link->update(['latest_episode' => null]);
    fakeReleases(12);
    app(NewEpisodes::class)->check();
    Notification::assertNothingSent();
    expect($this->link->fresh()->latest_episode)->toBe(12);

    $this->follow->update(['last_episode_read' => 20]);
    fakeReleases(15);
    app(NewEpisodes::class)->check();
    Notification::assertNothingSent();

    // A reader who never said where they are has read none of it.
    $this->follow->update(['last_episode_read' => null]);
    fakeReleases(16);
    app(NewEpisodes::class)->check();
    Notification::assertSentTo($this->user, NewEpisodeAvailable::class);
});

test('an unconfirmed platform, a link off its hosts, a series nobody follows and a source with no answer notify no one', function () {
    config(['bookflix.platforms.webtoon.confirmed' => false]);
    $source = fakeReleases(99);
    expect(app(NewEpisodes::class)->check())->toBe(0)->and($source->asked)->toBe(0);

    config(['bookflix.platforms.webtoon.confirmed' => true]);
    $this->link->update(['series_url' => 'https://elsewhere.test/s']);
    expect(app(NewEpisodes::class)->check())->toBe(0)->and($source->asked)->toBe(0);

    $this->link->update(['series_url' => 'https://example.com/s']);
    $this->follow->update(['notify' => false]);
    expect(app(NewEpisodes::class)->check())->toBe(0)->and($source->asked)->toBe(0);

    $this->follow->update(['notify' => true]);
    fakeReleases(null);
    expect(app(NewEpisodes::class)->check())->toBe(0)
        ->and($this->link->fresh()->latest_episode)->toBe(10)
        ->and($this->link->fresh()->latest_episode_checked_at)->not->toBeNull();
});

test('a deactivated account and a reader the story is now hidden from are not told', function () {
    $this->user->forceFill(['deactivated_at' => now()])->save();
    $gated = matureStory('Behind the Gate');
    PlatformLink::factory()->for($gated)->create(['platform' => 'webtoon', 'series_url' => 'https://example.com/g', 'latest_episode' => 10]);
    $closed = UserFollow::factory()->for($gated)->create(['platform' => 'webtoon', 'notify' => true]);
    $open = UserFollow::factory()->for(User::factory()->showsMature()->create())->for($gated)->create(['platform' => 'webtoon', 'notify' => true]);
    fakeReleases(12);

    expect(app(NewEpisodes::class)->check())->toBe(1);
    Notification::assertNotSentTo([$this->user, $closed->user], NewEpisodeAvailable::class);
    Notification::assertSentTo($open->user, NewEpisodeAvailable::class);
});

test('a provider that is down skips the series and leaves it first in line, and the run stops after five failures in a row or at a rate limit', function (Throwable $failure, int $asked) {
    foreach (range(1, 6) as $n) {
        $link = PlatformLink::factory()->create(['platform' => 'webtoon', 'series_url' => "https://example.com/{$n}", 'latest_episode' => 1, 'latest_episode_checked_at' => now()->subDay()]);
        UserFollow::factory()->for($link->media)->create(['platform' => 'webtoon', 'notify' => true]);
    }

    $source = fakeReleases($failure);

    expect(app(NewEpisodes::class)->check())->toBe(0)
        ->and($source->asked)->toBe($asked)
        ->and($this->link->fresh()->latest_episode)->toBe(10)
        ->and($this->link->fresh()->latest_episode_checked_at)->toBeNull();
    Notification::assertNothingSent();
})->with([
    'down' => [fn () => new ProviderUnavailable('down'), 5],
    'told to slow down' => [fn () => new RateLimitedByProvider(60), 1],
]);

test('the number comes from MangaUpdates, then from AniList for a series it lists as finished', function () {
    $ids = [];

    foreach (['mangaupdates' => '77', 'anilist' => '30002'] as $key => $id) {
        $ids[$key] = MediaExternalId::factory()->for($this->media)->for(ExternalSource::factory()->create(['key' => $key, 'enabled' => true]))->create(['external_id' => $id]);
    }

    Http::fake([
        'api.mangaupdates.com/v1/series/77' => Http::sequence()->push(['series_id' => 77, 'title' => 'A', 'latest_chapter' => 12])->push(['series_id' => 77, 'title' => 'A', 'latest_chapter' => 0])->push(null, 404),
        'graphql.anilist.co' => Http::response(['data' => ['Media' => ['id' => 30002, 'title' => ['romaji' => 'A'], 'chapters' => 15]]]),
    ]);

    app(NewEpisodes::class)->check();
    expect($this->link->fresh()->latest_episode)->toBe(12);
    Http::assertSentCount(1);

    app(NewEpisodes::class)->check(); // 0 is no answer
    expect($this->link->fresh()->latest_episode)->toBe(15);

    // A provider an admin switched off is not asked.
    ExternalSource::query()->update(['enabled' => false]);
    $sent = Http::recorded()->count();
    app(NewEpisodes::class)->check();
    expect(Http::recorded()->count())->toBe($sent)->and($this->link->fresh()->latest_episode)->toBe(15);
});

test('a story followed on two platforms is asked about once a run, and the check waits for the provider\'s own rate limit', function () {
    MediaExternalId::factory()->for($this->media)->for(ExternalSource::factory()->create(['key' => 'mangaupdates', 'enabled' => true]))->create(['external_id' => '77']);
    config(['bookflix.platforms.tapas.confirmed' => true]);
    PlatformLink::factory()->for($this->media)->create(['platform' => 'tapas', 'series_url' => 'https://tapas.io/s', 'latest_episode' => 1]);
    UserFollow::factory()->for($this->media)->create(['platform' => 'tapas', 'notify' => true]);
    Http::fake(['api.mangaupdates.com/*' => Http::response(['series_id' => 77, 'title' => 'A', 'latest_chapter' => 12])]);

    expect(app(NewEpisodes::class)->check())->toBe(2);
    Http::assertSentCount(1);

    // The bucket is empty: the run waits a minute for it, and with no luck leaves the series for next time.
    $checked = $this->link->fresh()->latest_episode_checked_at;
    foreach (range(1, 40) as $ignored) {
        RateLimiter::hit(md5('provider:mangaupdates'), 60);
    }
    $this->travel(5)->seconds();
    app(NewEpisodes::class)->check();
    Http::assertSentCount(1);
    Sleep::assertSleptTimes(1);
    expect($this->link->fresh()->latest_episode_checked_at->eq($checked))->toBeTrue();
});

test('the command copies newly verified links first, tells the followers, deletes old notices, and runs every six hours', function () {
    fakeReleases(12);
    $verified = Media::factory()->create();
    ContentSource::factory()->for($verified)->verified()->create(['access_type' => AccessType::ExternalLink, 'url' => 'https://example.com/new']);

    foreach ([91, 89] as $days) {
        DB::table('notifications')->insert(['id' => (string) Str::uuid(), 'type' => NewEpisodeAvailable::class, 'notifiable_type' => User::class, 'notifiable_id' => $this->user->id, 'data' => '{}', 'created_at' => now()->subDays($days), 'updated_at' => now()]);
    }

    $this->artisan('bookflix:check-new-episodes')->expectsOutputToContain('1 new-episode notice')->assertSuccessful();

    expect(PlatformLink::query()->where('media_id', $verified->id)->value('platform'))->toBe('webtoon')
        ->and(DB::table('notifications')->count())->toBe(1);

    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'bookflix:check-new-episodes'));
    expect($event?->expression)->toBe('0 */6 * * *')->and($event->withoutOverlapping)->toBeTrue();
});
