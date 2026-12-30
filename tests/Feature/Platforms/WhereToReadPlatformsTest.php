<?php

use App\Models\ContentSource;
use App\Models\Media;
use App\Models\PlatformLink;
use App\Models\User;
use App\Models\UserFollow;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * The "Where to read" card with official platforms: a platform is on the page only while the registry has it confirmed and the address is on its host.
 */

afterEach(fn () => Livewire::flushState());

beforeEach(function () {
    Storage::fake(ContentSource::disk());

    $this->reader = User::factory()->create();
    $this->media = Media::factory()->novel()->create(['title' => 'Vagabond Tides']);
    $this->page = fn () => Livewire::actingAs($this->reader)->test('pages::stories.show', ['slug' => $this->media->slug]);
    $this->link = fn (array $attributes = []) => ContentSource::factory()->for($this->media)->licensed()->externalLink()->verified()->create($attributes);
    $this->confirm = fn (string $key, array $hosts) => config(["bookflix.platforms.{$key}.confirmed" => true, "bookflix.platforms.{$key}.url_patterns" => $hosts]);
});

test('an unconfirmed platform never renders, with or without a link row', function () {
    PlatformLink::factory()->for($this->media)->create(['platform' => 'webtoon', 'series_url' => 'https://www.webtoons.com/s']);

    ($this->page)()->assertDontSee('Webtoon')->assertDontSee('Follow on')->assertDontSee('https://www.webtoons.com/s')->assertDontSee('Where to read');
});

test('a confirmed platform shows its name as text, a follow button and a new-tab link with noopener', function () {
    ($this->confirm)('webtoon', ['example.com']);
    PlatformLink::factory()->for($this->media)->create(['platform' => 'webtoon', 'series_url' => 'https://example.com/s']);

    $html = ($this->page)()->assertSee('Where to read')->assertSee('Webtoon')->assertSee('Follow on Webtoon')->assertSee('https://example.com/s', false)->html();
    $card = substr($html, (int) strpos($html, 'aria-labelledby="where-to-read"'));

    expect($card)->toContain('target="_blank" rel="noopener noreferrer"')
        ->and(substr($card, 0, (int) strpos($card, '</section>')))->not->toContain('<img');
});

test('while a platform is unconfirmed its old external_link row still shows; once confirmed only the platform_links entry does', function () {
    config(['bookflix.platforms.tapas.url_patterns' => ['tapas.io']]);
    ($this->link)(['url' => 'https://tapas.io/series/x', 'rights_holder' => 'Tapas Row']);
    PlatformLink::factory()->for($this->media)->create(['platform' => 'tapas', 'series_url' => 'https://tapas.io/series/x']);

    ($this->page)()->assertSee('Tapas Row')->assertDontSee('Follow on');

    config(['bookflix.platforms.tapas.confirmed' => true]);

    ($this->page)()->assertDontSee('Tapas Row')->assertSee('Tapas');
});

test('an old row whose platform is confirmed but that has no platform link yet keeps showing, so confirming never loses a link', function () {
    ($this->confirm)('tapas', ['tapas.io']);
    ($this->link)(['url' => 'https://tapas.io/series/x', 'rights_holder' => 'Tapas Row']);

    ($this->page)()->assertSee('Tapas Row');
});

test('a platform link whose url fails the registry host check is not rendered', function () {
    ($this->confirm)('webtoon', ['webtoons.com']);
    PlatformLink::factory()->for($this->media)->create(['platform' => 'webtoon', 'series_url' => 'https://evil.example/s']);

    ($this->page)()->assertDontSee('evil.example')->assertDontSee('Follow on');
});

test('a guest sees no platform and no follow button, as they see no other link out', function () {
    ($this->confirm)('webtoon', ['example.com']);
    PlatformLink::factory()->for($this->media)->create(['platform' => 'webtoon', 'series_url' => 'https://example.com/s']);

    $this->get(route('stories.show', $this->media->slug))->assertOk()->assertDontSee('Webtoon')->assertDontSee('Where to read');
});

test('with a file to open the card is hidden, unless the reader already follows the story', function () {
    ($this->confirm)('webtoon', ['example.com']);
    PlatformLink::factory()->for($this->media)->create(['platform' => 'webtoon', 'series_url' => 'https://example.com/s']);
    ContentSource::factory()->for($this->media)->publicDomain()->verified()->ready()->create();

    ($this->page)()->assertSee('Start reading')->assertDontSee('Webtoon')->assertDontSee('Where to read');

    UserFollow::factory()->for($this->reader)->for($this->media)->create(['last_episode_read' => 3]);

    ($this->page)()->assertSee('Start reading')->assertSee('Continue on Webtoon, Episode 4')->assertDontSee('Where to read');
});
