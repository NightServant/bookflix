<?php

use App\Catalog\Ingestion\Deduplicator;
use App\Models\Media;
use App\Models\PlatformLink;
use App\Models\User;
use App\Models\UserFollow;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Schema;

test('episodeUrl fills {episode} and refuses a template that is not https or lacks the placeholder', function () {
    $link = PlatformLink::factory()->make(['episode_url_template' => 'https://example.com/ep/{episode}']);

    expect($link->episodeUrl(43))->toBe('https://example.com/ep/43')
        ->and(PlatformLink::factory()->make(['episode_url_template' => null])->episodeUrl(3))->toBeNull()
        ->and(PlatformLink::factory()->make(['episode_url_template' => 'http://example.com/{episode}'])->episodeUrl(3))->toBeNull()
        ->and(PlatformLink::factory()->make(['episode_url_template' => 'https://example.com/ep'])->episodeUrl(3))->toBeNull();
});

test('a story has one link per platform, and a reader one follow per story and platform', function () {
    $link = PlatformLink::factory()->create(['regions' => ['PH', 'US']]);
    $follow = UserFollow::factory()->create(['media_id' => $link->media_id]);

    expect($link->fresh()->regions)->toBe(['PH', 'US'])
        ->and($follow->fresh()->notify)->toBeTrue()
        ->and($follow->link()?->is($link))->toBeTrue()
        ->and($follow->user->follows()->sole()->is($follow))->toBeTrue()
        ->and(UserFollow::factory()->create(['platform' => 'tapas'])->link())->toBeNull()
        ->and(fn () => PlatformLink::factory()->create(['media_id' => $link->media_id]))->toThrow(UniqueConstraintViolationException::class);
});

test('a reader gets no country and no episode emails until they ask', function () {
    $profile = User::factory()->create()->profile->fresh();

    expect($profile->country)->toBeNull()
        ->and($profile->email_new_episodes)->toBeFalse()
        ->and(Schema::hasTable('notifications'))->toBeTrue();
});

test('a merge moves platform links and follows to the story that stays, one per platform, keeping the furthest episode', function () {
    [$winner, $loser] = Media::factory()->count(2)->create();
    $kept = PlatformLink::factory()->for($winner)->create(['platform' => 'webtoon']);
    PlatformLink::factory()->for($loser)->create(['platform' => 'webtoon']);
    $moved = PlatformLink::factory()->for($loser)->create(['platform' => 'tapas']);
    $both = UserFollow::factory()->for($winner)->create(['last_episode_read' => 4]);
    UserFollow::factory()->for($loser)->for($both->user)->create(['last_episode_read' => 9]);
    $only = UserFollow::factory()->for($loser)->create(['last_episode_read' => 2]);

    app(Deduplicator::class)->merge($winner, $loser);

    expect(PlatformLink::query()->orderBy('id')->pluck('media_id', 'id')->all())->toBe([$kept->id => $winner->id, $moved->id => $winner->id])
        ->and($both->fresh()->last_episode_read)->toBe(9)
        ->and($only->fresh()->media_id)->toBe($winner->id)
        ->and(UserFollow::count())->toBe(2);
});
