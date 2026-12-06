<?php

use App\Models\ContentSource;
use App\Models\Media;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/*
 * The public reading-apps help page (Task 7.6, P7-R10): seven free apps in a fixed order, each linked only to its own site in a new tab.
 */

/**
 * The page's own content, without the layout's header and footer (the footer links to the catalogs Bookflix draws from).
 */
function readingAppsMain(string $html): string
{
    preg_match('/<main\b.*?<\/main>/s', $html, $match);

    return $match[0] ?? '';
}

test('the page is public and lists exactly the seven apps in order', function () {
    $this->get(route('help.reading-apps'))->assertOk()
        ->assertSee('<title>Free reading apps', false)
        ->assertSeeInOrder(['Readest', 'Koodo Reader', 'KOReader', 'Foliate', 'Thorium Reader', 'Sumatra PDF', 'calibre'])
        ->assertSee('ignore its download plugins');

    $this->actingAs(User::factory()->create())->get(route('help.reading-apps'))->assertOk();
});

test('every external link goes to exactly these official hosts and opens safely', function () {
    $html = readingAppsMain($this->get(route('help.reading-apps'))->getContent());

    preg_match_all('#<a [^>]*href="(https?://[^"]+)"[^>]*>#', $html, $m);
    $external = collect($m[1])->reject(fn ($url) => str_starts_with($url, config('app.url')))->map(fn ($url) => parse_url($url, PHP_URL_HOST))->unique()->values()->all();

    expect($external)->toBe(['readest.com', 'koodoreader.com', 'koreader.rocks', 'johnfactotum.github.io', 'thoriumreader.com', 'sumatrapdfreader.org', 'calibre-ebook.com']);

    preg_match_all('#<a [^>]*href="https?://(?!'.preg_quote(parse_url(config('app.url'), PHP_URL_HOST), '#').')[^"]+"[^>]*>#', $html, $links);

    expect($links[0])->toHaveCount(7)
        ->each(fn ($link) => $link->toContain('target="_blank"')->toContain('rel="noopener noreferrer"'));
    expect(substr_count($html, '(opens in a new tab)'))->toBe(7);
});

test('the page links to the terms and the privacy policy and has one h1', function () {
    $html = readingAppsMain($this->get(route('help.reading-apps'))->getContent());

    expect($html)->toContain(route('legal.terms'))->toContain(route('legal.privacy'))
        ->and(substr_count($html, '<h1'))->toBe(1);
});

test('the landing footer and a hosted story page link to it', function () {
    $this->get(route('landing'))->assertOk()->assertSee(route('help.reading-apps'), false)->assertSee('Reading apps');

    Storage::fake(ContentSource::disk());
    $media = Media::factory()->novel()->create();
    ContentSource::factory()->for($media)->publicDomain()->verified()->ready()->create(['jurisdiction' => 'the United States']);

    $this->actingAs(User::factory()->create())->get(route('stories.show', $media->slug))->assertOk()
        ->assertSeeInOrder(['Public domain in the United States.', 'See free reading apps'])
        ->assertSee(route('help.reading-apps'), false);
});

test('the config holds exactly the seven urls and nothing else', function () {
    expect(collect(config('bookflix.reading_apps'))->pluck('url')->all())->toBe([
        'https://readest.com', 'https://koodoreader.com', 'https://koreader.rocks', 'https://johnfactotum.github.io/foliate/',
        'https://thoriumreader.com', 'https://sumatrapdfreader.org', 'https://calibre-ebook.com',
    ])
        ->and(collect(config('bookflix.reading_apps'))->every(fn (array $app) => array_keys($app) === ['name', 'url', 'platforms', 'good_for']))->toBeTrue();
});
