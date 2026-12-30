<?php

use App\Models\Collection;
use App\Models\Media;
use App\Models\Series;
use App\Models\User;
use App\Support\MetaDescription;
use Database\Seeders\DeweySeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

/*
 * Titles and descriptions (Task 6.1): every page is titled "{Page} | Bookflix" and has one non-empty meta description, its own or the one its
 * route has in `bookflix.seo.descriptions`, with the same title and description in its share tags and a canonical link to itself.
 */

beforeEach(function () {
    Http::fake(['*' => Http::response(['status' => 'ok'])]);
});

/** @return array{title: ?string, description: list<string>, og_title: ?string, og_description: ?string, canonical: ?string} */
function pageMeta(string $html): array
{
    $first = fn (string $query) => ($node = htmlQuery($html, $query)->item(0)) ? $node->nodeValue : null;

    return [
        'title' => ($title = htmlQuery($html, '//title')->item(0)) ? trim($title->textContent) : null,
        'description' => array_map(fn ($node) => $node->nodeValue, iterator_to_array(htmlQuery($html, '//meta[@name="description"]/@content'))),
        'og_title' => $first('//meta[@property="og:title"]/@content'),
        'og_description' => $first('//meta[@property="og:description"]/@content'),
        'canonical' => $first('//link[@rel="canonical"]/@href'),
    ];
}

test('every page title is "{Page} | Bookflix" and carries one description, the same in its share tags', function (string $route, string $actor) {
    $user = match ($actor) {
        'guest' => null,
        'admin' => User::factory()->admin()->create(),
        'unverified' => User::factory()->unverified()->create(),
        'new reader' => User::factory()->notOnboarded()->create(),
        default => User::factory()->create(),
    };
    $user && $this->actingAs($user);
    $this->withSession(['auth.password_confirmed_at' => time()]);

    $meta = pageMeta($this->get(route($route))->assertOk()->getContent());
    $mapped = ((array) config('bookflix.seo.descriptions'))[$route] ?? null;

    expect($meta['title'])->toMatch('/^[^|]+ \| Bookflix$/')
        ->and($meta['description'])->toHaveCount(1)
        ->and($meta['description'][0])->not->toBe('')
        ->and($meta['og_title'])->toBe($meta['title'])
        ->and($meta['og_description'])->toBe($meta['description'][0])
        ->and($meta['canonical'])->toBe(route($route));

    if (! in_array($route, ['landing', 'legal.privacy', 'legal.terms', 'help.reading-apps', 'publish'], true)) {
        expect($meta['description'][0])->toBe($mapped ?? config('bookflix.seo.default_description'));
    }
})->with([
    'landing' => ['landing', 'guest'], 'login' => ['login', 'guest'], 'register' => ['register', 'guest'], 'forgot' => ['password.request', 'guest'],
    'privacy policy' => ['legal.privacy', 'guest'], 'terms' => ['legal.terms', 'guest'], 'reading apps' => ['help.reading-apps', 'guest'], 'publish' => ['publish', 'guest'],
    'verify' => ['verification.notice', 'unverified'], 'onboarding' => ['onboarding', 'new reader'],
    'home' => ['home', 'reader'], 'search' => ['search', 'reader'], 'discover' => ['discover', 'reader'], 'explore' => ['explore.index', 'reader'],
    'library' => ['library.index', 'reader'], 'upload' => ['library.upload', 'reader'], 'collections' => ['collections.index', 'reader'],
    'history' => ['history.index', 'reader'], 'profile' => ['profile.show', 'reader'], 'assistant' => ['assistant', 'reader'],
    'settings' => ['settings.edit', 'reader'], 'confirm password' => ['password.confirm', 'reader'],
    'admin' => ['admin.index', 'admin'], 'admin classifications' => ['admin.classifications', 'admin'], 'admin content' => ['admin.content', 'admin'], 'admin duplicates' => ['admin.duplicates', 'admin'],
    'admin media' => ['admin.media.index', 'admin'], 'admin models' => ['admin.models', 'admin'], 'admin models compare' => ['admin.models.compare', 'admin'], 'admin sync' => ['admin.providers', 'admin'],
    'admin reports' => ['admin.moderation', 'admin'], 'admin staff picks' => ['admin.staff-picks', 'admin'], 'admin applications' => ['admin.applications', 'admin'], 'admin licences' => ['admin.licenses', 'admin'], 'admin users' => ['admin.users', 'admin'], 'admin settings' => ['admin.settings', 'admin'],
]);

test('every description the map holds is for a route that exists', function () {
    foreach (array_keys((array) config('bookflix.seo.descriptions')) as $name) {
        expect(Route::has($name))->toBeTrue("`{$name}` is not a route");
    }
});

test('a story is titled "{title} by {author} | Bookflix" and described by its synopsis, for a guest and a reader', function () {
    $media = fullMedia();

    foreach ([null, User::factory()->create()] as $viewer) {
        $viewer && $this->actingAs($viewer);
        $meta = pageMeta($this->get(route('stories.show', $media->slug))->assertOk()->getContent());

        expect($meta['title'])->toBe('Dune by Frank Herbert | Bookflix')
            ->and($meta['description'])->toBe([MetaDescription::make($media->description)])
            ->and($meta['canonical'])->toBe(route('stories.show', $media->slug));
    }
});

test('a story with no creator has no "by", and one with no synopsis gets a fallback description, never an empty one', function () {
    $media = Media::factory()->create(['title' => 'Plain Tale', 'description' => null]);

    $meta = pageMeta($this->actingAs(User::factory()->create())->get(route('stories.show', $media->slug))->assertOk()->getContent());

    expect($meta['title'])->toBe('Plain Tale | Bookflix')
        ->and($meta['description'])->toBe(['Plain Tale on Bookflix. See its summary, its series and where it sits in the library.']);
});

test('a long synopsis is trimmed to 155 characters on a word boundary in the story description', function () {
    $media = Media::factory()->create(['description' => str_repeat('word ', 60)]);

    $meta = pageMeta($this->actingAs(User::factory()->create())->get(route('stories.show', $media->slug))->getContent());

    expect($meta['description'])->toBe([rtrim(str_repeat('word ', 31)).'…']);
});

test('the canonical link drops the query string', function () {
    $media = fullMedia();

    $meta = pageMeta($this->get(route('stories.show', ['slug' => $media->slug, 'tab' => 'reviews']))->assertOk()->getContent());

    expect($meta['canonical'])->toBe(route('stories.show', $media->slug));
});

test('series, shelf and collection pages name themselves in the title and describe themselves', function () {
    $this->seed(DeweySeeder::class);
    $reader = User::factory()->create();
    $this->actingAs($reader);
    $series = Series::factory()->create(['title' => 'Dune Chronicles', 'description' => 'Six novels.']);
    $bare = Series::factory()->create(['title' => 'Bare Series', 'description' => null]);
    $collection = Collection::factory()->for($reader)->create(['name' => 'Desert Books', 'description' => null]);

    expect(pageMeta($this->get(route('series.show', $series->slug))->getContent()))->toMatchArray(['title' => 'Dune Chronicles | Bookflix', 'description' => ['Six novels.']])
        ->and(pageMeta($this->get(route('series.show', $bare->slug))->getContent())['description'])->toBe(['Every volume of Bare Series in reading order.'])
        ->and(pageMeta($this->get(route('explore.show', '813'))->getContent()))->toMatchArray([
            'title' => '813 American Fiction | Bookflix',
            'description' => ['Stories shelved under 813 American Fiction in the Bookflix library, from its sections down to single stories.'],
        ])
        ->and(pageMeta($this->get(route('collections.show', $collection->slug))->getContent()))->toMatchArray(['title' => 'Desert Books | Bookflix', 'description' => ['A collection of stories on Bookflix.']]);
});

test('a description with quotes and ampersands is escaped once in the tag', function () {
    $media = Media::factory()->create(['title' => 'Q', 'description' => 'Fish & "Chips" <b>now</b>']);

    $html = $this->actingAs(User::factory()->create())->get(route('stories.show', $media->slug))->getContent();

    expect($html)->toContain('<meta name="description" content="Fish &amp; &quot;Chips&quot; now">');
});
