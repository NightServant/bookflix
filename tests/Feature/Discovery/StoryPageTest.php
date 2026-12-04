<?php

use App\Actions\Library\AddToLibrary;
use App\Catalog\Ingestion\Deduplicator;
use App\Discovery\SimilarMedia;
use App\Enums\ReadingStatus;
use App\Models\ContentWarning;
use App\Models\ExternalSource;
use App\Models\Genre;
use App\Models\Media;
use App\Models\MediaExternalId;
use App\Models\MediaSummary;
use App\Models\Series;
use App\Models\Theme;
use App\Models\User;
use Database\Seeders\DeweySeeder;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/**
 * @return array{Media, Media, Media, Media}
 */
function similarFixture(): array
{
    $base = Media::factory()->create(['title' => 'Base']);
    $sibling = Media::factory()->create(['title' => 'Sibling']);
    $sharesGenre = Media::factory()->create(['title' => 'Shares Genre']);
    $unrelated = Media::factory()->create(['title' => 'Unrelated']);

    $series = Series::factory()->create();
    $base->series()->attach($series, ['position' => 1]);
    $sibling->series()->attach($series, ['position' => 2]);

    $genre = Genre::factory()->create();
    $base->genres()->attach($genre);
    $sharesGenre->genres()->attach($genre);

    return [$base, $sibling, $sharesGenre, $unrelated];
}

test('the story page renders its sections', function () {
    $m = fullMedia();

    $this->actingAs(User::factory()->create())->get(route('stories.show', $m->slug))
        ->assertOk()
        ->assertSee($m->title)
        ->assertSee('Duna')
        ->assertSee('Frank Herbert')
        ->assertSee('Chilton Books')
        ->assertSee('Science Fiction')
        ->assertSee('Politics')
        ->assertSee('Desert')
        ->assertSee('A desert planet and the spice that rules it.')
        ->assertSee('American Fiction')
        ->assertSee('Content Warnings')
        ->assertSee('Violence')
        ->assertSee('Data from')
        ->assertSee('Book data from Open Library (openlibrary.org).')
        ->assertSee('Dune Messiah')
        ->assertSee('Dune: The Movie')
        ->assertSee('Adaptation');
});

test('the story page carries the readers library controls, with the add cta first for a story not in the library', function () {
    $m = fullMedia();
    $user = User::factory()->create();

    $html = $this->actingAs($user)->get(route('stories.show', $m->slug))->assertOk()->assertSeeLivewire('library-controls')->getContent();
    expect(htmlQuery($html, '//main//button[normalize-space()="Add to Library"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//main//button[@aria-label="Favorite"][@aria-pressed="false"]')->length)->toBe(1);

    app(AddToLibrary::class)->handle($user, $m, ReadingStatus::Reading);

    $html = $this->actingAs($user)->get(route('stories.show', $m->slug))->assertOk()->getContent();
    expect(htmlQuery($html, '//main//button[normalize-space()="Add to Library"]')->length)->toBe(0)
        ->and(htmlQuery($html, '//main//button[@data-test="library-status"][normalize-space()="Reading"]')->length)->toBe(1);
});

test('the see the series cta is quiet next to the library controls, which hold the one primary button', function () {
    $m = fullMedia();

    $html = $this->actingAs(User::factory()->create())->get(route('stories.show', $m->slug))->assertOk()->getContent();

    expect(htmlQuery($html, '//a[@href="'.route('series.show', $m->series->first()->slug).'"][normalize-space()="See the series"][contains(@class,"bg-zinc-800/5")]')->length)->toBe(1)
        ->and(htmlQuery($html, '//main//button[normalize-space()="Add to Library"][contains(@class,"bg-[var(--color-accent)]")]')->length)->toBe(1);
});

test('the page has one h1, the title, and sets the document title', function () {
    $m = fullMedia();

    $html = $this->actingAs(User::factory()->create())->get(route('stories.show', $m->slug))->assertOk()->getContent();

    expect(substr_count($html, '<h1'))->toBe(1)
        ->and(htmlQuery($html, '//h1')->item(0)->textContent)->toContain('Dune')
        ->and(htmlQuery($html, '//title')->item(0)->textContent)->toContain('Dune');
});

test('the rating shows through the rating display', function () {
    $m = fullMedia();

    $this->actingAs(User::factory()->create())->get(route('stories.show', $m->slug))
        ->assertSee('Rated 4.5 out of 5 from 120 ratings');
});

test('tabs lead the series and related content, only for what the story has, and every story has Reviews', function () {
    $m = fullMedia();
    $plain = Media::factory()->create();

    $full = $this->actingAs(User::factory()->create())->get(route('stories.show', $m->slug))->getContent();
    $bare = $this->get(route('stories.show', $plain->slug))->getContent();

    $tabs = fn (string $html): array => collect(htmlQuery($html, '//*[@role="tab"]'))->map(fn ($tab) => trim($tab->textContent))->all();

    expect($tabs($full))->toBe(['Overview', 'Series', 'Related', 'Reviews'])
        ->and($tabs($bare))->toBe(['Overview', 'Reviews']);
});

test('genres and themes link to search with that filter, tags to a text search', function () {
    $m = fullMedia();

    $html = $this->actingAs(User::factory()->create())->get(route('stories.show', $m->slug))->getContent();

    expect(htmlQuery($html, '//a[@href="'.e(route('search', ['filters' => ['genres' => ['science-fiction']]])).'"]')->length)->toBeGreaterThan(0)
        ->and(htmlQuery($html, '//a[@href="'.e(route('search', ['filters' => ['themes' => ['politics']]])).'"]')->length)->toBeGreaterThan(0)
        ->and(htmlQuery($html, '//a[@href="'.e(route('search', ['q' => 'Desert'])).'"]')->length)->toBeGreaterThan(0);
});

test('the primary class is the breadcrumb, only the secondary public classes are listed under "Also Shelved In"', function () {
    $m = fullMedia();
    classified($m, '823', type: 'secondary');
    classified($m, '833', type: 'secondary', status: 'rejected');

    $html = $this->actingAs(User::factory()->create())->get(route('stories.show', $m->slug))->getContent();

    expect(htmlQuery($html, '//nav[@aria-label="Breadcrumb"]//*[@aria-current="page"][contains(., "813")]')->length)->toBe(1)
        ->and(htmlQuery($html, '//section[h2[normalize-space()="Also Shelved In"]]//a[@href="'.route('explore.show', '823').'"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//section[h2[normalize-space()="Also Shelved In"]]//a[@href="'.route('explore.show', '813').'"]')->length)->toBe(0)
        ->and($html)->not->toContain('German Fiction');
});

test('hidden classifications are not shown on the page', function () {
    (new DeweySeeder)->run();
    $m = classified(Media::factory()->create(), '813', status: 'rejected');

    $this->actingAs(User::factory()->create())->get(route('stories.show', $m->slug))->assertDontSee('Literature');
});

test('the breadcrumb sits above the title', function () {
    $m = fullMedia();

    $this->actingAs(User::factory()->create())->get(route('stories.show', $m->slug))
        ->assertSeeInOrder(['Breadcrumb', 'Explore the Library', '800 Literature', '810 American Literature', '813 American Fiction', '<h1'], false);
});

test('the content warnings accordion is absent when there are none', function () {
    $m = Media::factory()->create();
    $this->actingAs(User::factory()->create())->get(route('stories.show', $m->slug))->assertDontSee('Content Warnings');
});

test('only warnings recorded as present or disputed are listed, never verified absent or unknown ones', function () {
    $m = Media::factory()->create();
    foreach (['present' => 'Gore', 'disputed' => 'Torture', 'absent' => 'Nudity', 'unknown' => 'Stalking'] as $status => $name) {
        $m->warnings()->attach(ContentWarning::factory()->create(['name' => $name, 'slug' => Str::slug($name)]), ['status' => $status]);
    }

    $this->actingAs(User::factory()->create())->get(route('stories.show', $m->slug))
        ->assertOk()->assertSee('Content Warnings')
        ->assertSee('Gore')->assertSee('Torture')->assertSee('sources disagree')
        ->assertDontSee('Nudity')->assertDontSee('Stalking');
});

test('a story with only verified absent or unknown warnings shows no warnings section', function () {
    $m = Media::factory()->create();
    $m->warnings()->attach(ContentWarning::factory()->create(['name' => 'Nudity']), ['status' => 'absent']);
    $m->warnings()->attach(ContentWarning::factory()->create(['name' => 'Gore']), ['status' => 'unknown']);

    $this->actingAs(User::factory()->create())->get(route('stories.show', $m->slug))->assertOk()->assertDontSee('Content Warnings');
});

test('the old content warning list is no longer what the page reads', function () {
    $m = Media::factory()->create(['content_warnings' => ['Only In The Old Column']]);

    $this->actingAs(User::factory()->create())->get(route('stories.show', $m->slug))->assertOk()->assertDontSee('Only In The Old Column')->assertDontSee('Content Warnings');
});

test('genres and themes come from the taxonomy tables, a subgenre shown by its own name', function () {
    $this->seed(TaxonomySeeder::class);
    $m = Media::factory()->create();
    $m->genres()->attach(Genre::where('slug', 'isekai')->first());
    $m->themes()->attach(Theme::where('slug', 'found-family')->first());

    $html = $this->actingAs(User::factory()->create())->get(route('stories.show', $m->slug))->assertOk()->assertSee('Isekai')->assertSee('Found Family')->getContent();

    expect(htmlQuery($html, '//a[@href="'.e(route('search', ['filters' => ['genres' => ['isekai']]])).'"]')->length)->toBeGreaterThan(0)
        ->and(htmlQuery($html, '//a[@href="'.e(route('search', ['filters' => ['themes' => ['found-family']]])).'"]')->length)->toBeGreaterThan(0);
});

test('attribution is left out for a source without one', function () {
    $m = Media::factory()->create();
    MediaExternalId::factory()->create(['media_id' => $m->id, 'external_source_id' => ExternalSource::factory()->create(['attribution' => ''])->id]);

    $this->actingAs(User::factory()->create())->get(route('stories.show', $m->slug))->assertDontSee('Data from');
});

test('series neighbours link in both directions and are absent for the first/last or standalone story', function () {
    $series = Series::factory()->create(['title' => 'Trilogy']);
    [$one, $two, $three] = Media::factory()->count(3)->sequence(['title' => 'Part One'], ['title' => 'Part Two'], ['title' => 'Part Three'])->create();
    $one->series()->attach($series, ['position' => 1]);
    $two->series()->attach($series, ['position' => 2]);
    $three->series()->attach($series, ['position' => 3]);
    $alone = Media::factory()->create();

    $this->actingAs(User::factory()->create());

    $nav = fn (Media $media): array => collect(htmlQuery($this->get(route('stories.show', $media->slug))->getContent(), '//nav[@aria-label="Series navigation"]//a'))
        ->map(fn ($link) => [trim(preg_replace('/\s+/', ' ', $link->textContent)), $link->getAttribute('href')])->all();

    expect($nav($two))->toBe([['Previous in series Part One', route('stories.show', $one->slug)], ['Next in series Part Three', route('stories.show', $three->slug)]])
        ->and($nav($one))->toBe([['Next in series Part Two', route('stories.show', $two->slug)]])
        ->and($nav($three))->toBe([['Previous in series Part Two', route('stories.show', $two->slug)]])
        ->and($nav($alone))->toBe([]);
});

test('the series tab lists the volumes in reading order, those without a position last', function () {
    $series = Series::factory()->create();
    [$late, $early, $loose] = Media::factory()->count(3)->sequence(['title' => 'Late'], ['title' => 'Early'], ['title' => 'Loose'])->create();
    $late->series()->attach($series, ['position' => 2]);
    $early->series()->attach($series, ['position' => 1]);
    $loose->series()->attach($series, ['label' => 'Omnibus']);

    $this->actingAs(User::factory()->create())->get(route('stories.show', $early->slug))
        ->assertSeeInOrder(['[01]', 'Early', '[02]', 'Late', '[Omnibus]', 'Loose']);
});

test('related stories show their relation', function () {
    $media = Media::factory()->create();
    $media->relations()->attach(Media::factory()->create(['title' => 'The Prequel']), ['relation' => 'prequel']);
    $media->relations()->attach(Media::factory()->create(['title' => 'The Spin Off']), ['relation' => 'spin_off']);

    $this->actingAs(User::factory()->create())->get(route('stories.show', $media->slug))
        ->assertSee('The Prequel')->assertSee('[Prequel]', false)->assertSee('[Spin Off]', false);
});

test('a soft deleted story is a 404', function () {
    $m = Media::factory()->create();
    $m->delete();
    $this->actingAs(User::factory()->create())->get(route('stories.show', $m->slug))->assertNotFound();
});

test('a merged slug redirects with 301', function () {
    [$winner, $loser] = Media::factory()->count(2)->create();
    app(Deduplicator::class)->merge($winner, $loser);
    $this->actingAs(User::factory()->create())->get(route('stories.show', $loser->slug).'?sq=5&slug=x')
        ->assertStatus(301)->assertRedirect(route('stories.show', [$winner->slug, 'sq' => 5]));
});

test('a slug merged into a deleted story is a 404', function () {
    [$winner, $loser] = Media::factory()->count(2)->create();
    app(Deduplicator::class)->merge($winner, $loser);
    $winner->delete();

    $this->actingAs(User::factory()->create())->get(route('stories.show', $loser->slug))->assertNotFound();
});

test('an unknown slug is a 404', function () {
    $this->actingAs(User::factory()->create())->get('/stories/nope')->assertNotFound();
});

test('a guest can open a story page; the series and shelves it links to still ask them to sign in (P6-R5)', function () {
    $media = fullMedia();

    $this->get(route('stories.show', $media->slug))->assertOk()->assertSee('Dune');
    $this->get(route('series.show', $media->series->first()->slug))->assertRedirect(route('login'));
    $this->get(route('explore.show', '813'))->assertRedirect(route('login'));
});

test('similar media prefers series then shared genres and excludes itself', function () {
    [$base, $sibling, $sharesGenre, $unrelated] = similarFixture();
    expect(app(SimilarMedia::class)->for($base)->pluck('id')->all())->toBe([$sibling->id, $sharesGenre->id]);
});

test('similar media ranks by how many genres and themes are shared, then fills from the same division', function () {
    (new DeweySeeder)->run();
    $base = classified(Media::factory()->create(['title' => 'Base']), '813');
    [$genreA, $genreB] = Genre::factory()->count(2)->create();
    $theme = Theme::factory()->create();
    $base->genres()->attach([$genreA->id, $genreB->id]);
    $base->themes()->attach($theme);

    $one = Media::factory()->create(['title' => 'Shares one']);
    $one->genres()->attach($genreA);
    $three = Media::factory()->create(['title' => 'Shares three']);
    $three->genres()->attach([$genreA->id, $genreB->id]);
    $three->themes()->attach($theme);
    classified(Media::factory()->create(['title' => 'Same division']), '812');
    $elsewhere = classified(Media::factory()->create(['title' => 'Same class, other division']), '823');

    $titles = app(SimilarMedia::class)->for($base)->pluck('title')->all();

    expect($titles)->toBe(['Shares three', 'Shares one', 'Same division'])
        ->and($titles)->not->toContain($elsewhere->title);
});

test('similar media skips deleted and merged stories and honours the limit', function () {
    [$base, $sibling, $sharesGenre] = similarFixture();
    $sibling->delete();

    expect(app(SimilarMedia::class)->for($base)->pluck('id')->all())->toBe([$sharesGenre->id])
        ->and(app(SimilarMedia::class)->for($base, 0))->toHaveCount(0);
});

test('similar media comes with the relations a shelf tile and a preview read', function () {
    [$base] = similarFixture();

    $first = app(SimilarMedia::class)->for($base)->first();

    expect($first->relationLoaded('mediaType'))->toBeTrue()
        ->and($first->relationLoaded('publicPrimaryDewey'))->toBeTrue();
});

test('the story page runs a bounded number of queries', function () {
    Queue::fake(); // the view it records is queued work, not page work
    $m = fullMedia();
    $this->actingAs(User::factory()->create());
    DB::enableQueryLog();
    $this->get(route('stories.show', $m->slug))->assertOk();
    // Three of the 31 are the controls': the reader's rating, their library entry, and their collections (with whether each holds this story); one is the types the story also is; one is the summary; one is the story's content sources (the read action and Where to read).
    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(31);
});

test('the story page runs at most twenty seven queries once the similar ids are cached', function () {
    Queue::fake();
    $m = fullMedia();
    $this->actingAs(User::factory()->create());
    $this->get(route('stories.show', $m->slug))->assertOk();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->get(route('stories.show', $m->slug))->assertOk();

    // One of the twenty seven is the mature access gate (whether this story is behind it for the reader), another the reader's rating, another their library entry, another their collections, another the types the story also is, another the summary, another the story's content sources (the read action and Where to read).
    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(27);
});

test('similar media ids are kept an hour as plain ids and the rows are loaded fresh', function () {
    [$base, $sibling, $sharesGenre] = similarFixture();

    expect(app(SimilarMedia::class)->for($base)->pluck('id')->all())->toBe([$sibling->id, $sharesGenre->id])
        ->and(Cache::get("similar:v2:gated:{$base->id}:12"))->toBe([$sibling->id, $sharesGenre->id]);

    $sibling->delete();

    expect(app(SimilarMedia::class)->for($base)->pluck('id')->all())->toBe([$sharesGenre->id]);
});

test('the series tab lists five volumes either side of this one and links to all of them', function () {
    $series = Series::factory()->create();
    $volumes = collect(range(1, 30))->map(function (int $number) use ($series) {
        $volume = Media::factory()->create(['title' => "Volume {$number}"]);
        $series->media()->attach($volume, ['position' => $number]);

        return $volume;
    });

    $html = $this->actingAs(User::factory()->create())->get(route('stories.show', $volumes[14]->slug))->getContent();
    $indexes = array_map(fn ($node) => trim($node->textContent), iterator_to_array(htmlQuery($html, '//*[@data-index]')));

    expect($indexes)->toBe(array_map(fn (int $n) => '['.str_pad((string) $n, 2, '0', STR_PAD_LEFT).']', range(10, 20)))
        ->and(htmlQuery($html, '//a[@href="'.route('series.show', $series->slug).'"][contains(., "All 30 volumes")]')->length)->toBe(1);
});

test('the series tab starts at the first volume when this one is near the start', function () {
    $series = Series::factory()->create();
    $volumes = collect(range(1, 20))->map(function (int $number) use ($series) {
        $volume = Media::factory()->create(['title' => "Volume {$number}"]);
        $series->media()->attach($volume, ['position' => $number]);

        return $volume;
    });

    $html = $this->actingAs(User::factory()->create())->get(route('stories.show', $volumes[1]->slug))->getContent();

    expect(htmlQuery($html, '//*[@data-index]')->length)->toBe(7);
});

test('a story in a 300 volume series hydrates at most eleven volumes and stays within the query budget', function () {
    $series = Series::factory()->create();
    $volumes = Media::factory()->count(300)->create();
    DB::table('media_series')->insert($volumes->values()->map(fn (Media $volume, int $i): array => [
        'media_id' => $volume->id, 'series_id' => $series->id, 'position' => $i + 1, 'created_at' => now(), 'updated_at' => now(),
    ])->all());
    $middle = $volumes[149];
    $this->actingAs(User::factory()->create());

    // The similar shelf is its own (capped) list; what the series adds to the page must be the window only.
    $shelf = app(SimilarMedia::class)->for($middle)->pluck('id')->all();
    $hydrated = [];
    Media::retrieved(function (Media $media) use (&$hydrated): void {
        $hydrated[$media->id] = true;
    });
    DB::enableQueryLog();

    $this->get(route('stories.show', $middle->slug))->assertOk()
        ->assertSee('All 300 volumes')
        ->assertSeeInOrder([$volumes[148]->title, $volumes[150]->title]);

    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(27)
        ->and(count(array_diff(array_keys($hydrated), $shelf)))->toBeLessThanOrEqual(11);
});

test('the breadcrumb keeps its middle crumbs for a desktop and collapses them behind an ellipsis for a phone', function () {
    $m = fullMedia();

    $html = $this->actingAs(User::factory()->create())->get(route('stories.show', $m->slug))->getContent();

    // Two ancestors, each hidden below `sm`, and one ellipsis item that only shows there.
    expect(htmlQuery($html, '//nav[@aria-label="Breadcrumb"]//li[contains(@class,"sm:flex")][.//a]')->length)->toBe(2)
        ->and(htmlQuery($html, '//nav[@aria-label="Breadcrumb"]//li[contains(@class,"sm:hidden")][normalize-space()="…"]')->length)->toBe(1);
});

const LONG_DESCRIPTION = 'Bored on a riverbank, young Alice tumbles down a rabbit hole. She grows and shrinks, argues with a caterpillar and sits through a tea party that never ends.';

test('a current summary leads the story and the full description is one tap away', function () {
    $m = Media::factory()->create(['description' => LONG_DESCRIPTION]);
    MediaSummary::factory()->create(['media_id' => $m->id, 'summary' => 'Alice falls down a rabbit hole.', 'source_hash' => hash('sha256', LONG_DESCRIPTION)]);

    $html = $this->actingAs(User::factory()->create())->get(route('stories.show', $m->slug))->assertOk()->getContent();

    $button = htmlQuery($html, '//button[normalize-space(.)="Read the full description"]');
    $controls = $button->item(0)?->getAttribute('aria-controls');

    expect($html)->toContain('Alice falls down a rabbit hole.')
        ->and($button->length)->toBe(1)
        ->and($button->item(0)->getAttribute('aria-expanded'))->toBe('false')
        ->and(htmlQuery($html, '//*[@id="'.$controls.'"]')->item(0)?->textContent)->toContain('tumbles down a rabbit hole')
        ->and($html)->not->toContain('id="clamp-')
        ->and(strtolower($html))->not->toContain('ai-generated');
});

test('a summary of a changed description is not shown', function () {
    $m = Media::factory()->create(['description' => LONG_DESCRIPTION]);
    MediaSummary::factory()->create(['media_id' => $m->id, 'summary' => 'Stale words about something else.', 'source_hash' => hash('sha256', 'an older description')]);

    $this->actingAs(User::factory()->create())->get(route('stories.show', $m->slug))
        ->assertOk()
        ->assertDontSee('Stale words')
        ->assertDontSee('Read the full description')
        ->assertSee('tumbles down a rabbit hole');
});

test('a story with no summary shows its description as before', function () {
    $m = Media::factory()->create(['description' => LONG_DESCRIPTION]);

    $this->actingAs(User::factory()->create())->get(route('stories.show', $m->slug))
        ->assertOk()
        ->assertDontSee('Read the full description')
        ->assertSee('tumbles down a rabbit hole');
});

test('a summary without a description is not shown', function () {
    $m = Media::factory()->create(['description' => null]);
    MediaSummary::factory()->create(['media_id' => $m->id, 'summary' => 'Orphan summary words.', 'source_hash' => hash('sha256', '')]);

    $this->actingAs(User::factory()->create())->get(route('stories.show', $m->slug))->assertOk()->assertDontSee('Orphan summary words.');
});
