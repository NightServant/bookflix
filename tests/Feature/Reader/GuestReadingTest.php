<?php

use App\Enums\ContentFormat;
use App\Models\ContentSource;
use App\Models\Media;
use App\Models\ReadingProgress;
use App\Models\Series;
use App\Models\User;
use App\Reader\Cbz\CbzPageUrl;
use App\Reader\ContentAccessGate;
use App\Reader\ContentUrl;
use App\Reader\NextChapter;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * Guests read verified public-domain books (P7-R13): the reader page, the stream and comic pages open to a guest only for a public-domain file an
 * admin verified, ready and stored, on a story the mature gate does not hide. Everything else is refused. A guest's addresses are bound to a hash of
 * their session, their place stays in the browser, and a per-address throttle holds.
 */

afterEach(fn () => Livewire::flushState());

beforeEach(function () {
    Storage::fake(ContentSource::disk());
    RateLimiter::clear('guest:127.0.0.1');

    // A guest's browser sends its session cookie with every request; the test client does not, so a session-bound address is fetched with it.
    $this->asGuest = fn () => $this->withCookie(config('session.cookie'), session()->getId());
});

/**
 * A source of the given kind on a fresh novel: a verified public-domain EPUB unless `$case` names something a guest may not read.
 */
function guestCase(string $case): ContentSource
{
    $source = epubSource();

    match ($case) {
        'upload' => $source->update(['access_type' => 'user_owned', 'owner_user_id' => User::factory()->create()->id]),
        'unverified' => $source->update(['verified_at' => null, 'verified_by' => null]),
        'licensed' => $source->update(['access_type' => 'licensed', 'license' => 'CC BY 4.0']),
        'link' => $source->update(['access_type' => 'external_link', 'url' => 'https://example.org/book', 'storage_path' => null]),
        'mature' => $source->media->update(['age_rating' => 'adult']),
        default => null,
    };

    return $source->fresh();
}

test('a guest reads a verified public-domain EPUB: the page opens and the signed stream serves the bytes', function () {
    $source = epubSource();

    $page = $this->get(route('reader.show', $source->media->slug))->assertOk()->assertSee('data-guest="1"', false);

    preg_match('/data-stream-url="([^"]+)"/', $page->getContent(), $match);
    $url = html_entity_decode($match[1]);

    expect($url)->toContain('guest=')->not->toContain('user=');

    ($this->asGuest)()->get($url)->assertOk()->assertHeader('Content-Type', 'application/epub+zip');
});

test('a guest reads a verified public-domain CBZ page by page', function () {
    $source = comicSource('manga', 3);
    $url = CbzPageUrl::for(null, $source, 1);

    expect($url)->toContain('guest=')->not->toContain('user=');

    ($this->asGuest)()->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
});

test('a guest is refused every other file', function (string $case) {
    $source = guestCase($case);

    expect(app(ContentAccessGate::class)->allows(null, $source))->toBeFalse();

    ($this->asGuest)()->get(ContentUrl::for(null, $source))->assertForbidden();
})->with(['a reader upload' => 'upload', 'an unverified public-domain source' => 'unverified', 'a licensed source' => 'licensed', 'an external link' => 'link', 'a mature title' => 'mature']);

test('the reader page for those same files sends a guest to sign in, and a mature title is not found', function (string $case) {
    $source = guestCase($case);

    $response = $this->get(route('reader.show', $source->media->slug));

    $case === 'mature' ? $response->assertNotFound() : $response->assertRedirect(route('login'));
})->with(['upload', 'unverified', 'licensed', 'link', 'mature']);

test('a guest URL replayed from another session is refused', function () {
    $source = epubSource();
    $url = ContentUrl::for(null, $source);

    // No cookie: the request runs in a new session, whose hash is not the one signed.
    $this->get($url)->assertForbidden();
    $this->withCookie(config('session.cookie'), str_repeat('a', 40))->get($url)->assertForbidden();
});

test('a guest URL is refused to a signed-in reader, and a reader URL is refused to a guest', function () {
    $source = epubSource();
    $reader = User::factory()->create();
    $guestUrl = ContentUrl::for(null, $source);
    $readerUrl = ContentUrl::for($reader, $source);

    $this->actingAs($reader)->get($guestUrl)->assertForbidden();
    $this->actingAs($reader)->get($readerUrl)->assertOk();

    auth()->logout();

    ($this->asGuest)()->get($readerUrl)->assertForbidden();
});

test('a guest writes no reading_progress rows and reader.progress still needs sign in', function () {
    $source = epubSource();

    $this->get(route('reader.show', $source->media->slug))->assertOk();
    $this->postJson(route('reader.progress', $source->id), ['locator' => ['fraction' => 0.4], 'percent' => 40, 'seconds' => 30, 'client_session' => 'session-aaaa1111', 'client_seq' => 1])->assertUnauthorized();

    expect(ReadingProgress::count())->toBe(0);
});

test('the guest throttle answers 429 on the stream and on comic pages', function () {
    config(['bookflix.reader.guest_per_minute' => 2]);
    $book = epubSource();
    // Not comicSource(): each source helper fakes the disk afresh, which would drop the book's file.
    $comic = ContentSource::factory()->for(Media::factory()->manga())->publicDomain()->verified()->cbz(3)->create();

    ($this->asGuest)()->get(ContentUrl::for(null, $book))->assertOk();
    ($this->asGuest)()->get(CbzPageUrl::for(null, $comic, 1))->assertOk();
    ($this->asGuest)()->get(ContentUrl::for(null, $book))->assertTooManyRequests();
    ($this->asGuest)()->get(CbzPageUrl::for(null, $comic, 2))->assertTooManyRequests();
});

test('the guest throttle is 120 a minute by default and does not touch signed-in readers', function () {
    expect(config('bookflix.reader.guest_per_minute'))->toBe(120);

    config(['bookflix.reader.guest_per_minute' => 1]);
    $book = epubSource();
    $reader = User::factory()->create();

    foreach (range(1, 3) as $ignored) {
        $this->actingAs($reader)->get(ContentUrl::for($reader, $book))->assertOk();
    }
});

test('a signed-in reader still gets a user-bound URL and server progress (regression)', function () {
    $user = User::factory()->create();
    $source = epubSource();

    expect(ContentUrl::for($user, $source))->toContain('user='.$user->id)->not->toContain('guest=');

    $this->actingAs($user)->get(route('reader.show', $source->media->slug))->assertOk()->assertDontSee('data-guest="1"', false)
        ->assertDontSee('Sign in to keep your place on every device');
    $this->actingAs($user)->postJson(route('reader.progress', $source->id), ['locator' => ['fraction' => 0.4], 'percent' => 40, 'seconds' => 30, 'client_session' => 'session-aaaa1111', 'client_seq' => 1])->assertSuccessful();

    expect(ReadingProgress::where('user_id', $user->id)->count())->toBe(1);
});

test('a signed-in account still needs a verified email to read, and an admin is still sent to the admin side', function () {
    $source = epubSource();

    $this->actingAs(User::factory()->unverified()->create())->get(route('reader.show', $source->media->slug))->assertRedirect(route('verification.notice'));
    $this->actingAs(User::factory()->admin()->create())->get(route('reader.show', $source->media->slug))->assertRedirect(route('admin.index'));
});

test('a guest sees the jurisdiction notice and a Start reading action on the story, and the sign-in note while reading', function () {
    $source = epubSource();
    $source->update(['jurisdiction' => 'the Philippines']);

    $this->get(route('stories.show', $source->media->slug))->assertOk()
        ->assertSee('Public domain in the Philippines.')->assertSee("Check your local laws if you're elsewhere.")
        ->assertSee('Start reading')->assertSeeHtml('data-test="read-action"');

    $this->get(route('reader.show', $source->media->slug))->assertOk()
        ->assertSee('Sign in to keep your place on every device')->assertSeeHtml('data-reader="guest-note"');
});

test('a story a guest cannot read shows them no read action', function (string $case) {
    $source = guestCase($case);

    $this->get(route('stories.show', $source->media->slug))->assertOk()->assertDontSeeHtml('data-test="read-action"');
})->with(['upload', 'unverified', 'licensed']);

test('a guest gets the next-volume prompt as readable only when the next volume is also guest-readable', function () {
    $series = Series::factory()->create();
    $volume = function (int $position) use ($series): Media {
        $media = Media::factory()->novel()->create(['title' => 'Volume '.$position]);
        $series->media()->attach($media, ['position' => $position, 'label' => 'Volume '.$position]);

        return $media;
    };
    $v1 = $volume(1);
    $v2 = $volume(2);
    $file = ContentSource::factory()->for($v2)->publicDomain()->verified()->ready()->create();

    $next = app(NextChapter::class)->for($v1, null, null);

    expect($next->readable)->toBeTrue()->and($next->url)->toBe(route('reader.show', ['slug' => $v2->slug, 'source' => $file->id]));

    $file->update(['access_type' => 'licensed', 'license' => 'CC BY 4.0']);
    $next = app(NextChapter::class)->for($v1, null, null);

    expect($next->readable)->toBeFalse()->and($next->url)->toBe(route('stories.show', $v2->slug));

    $file->update(['access_type' => 'user_owned', 'owner_user_id' => User::factory()->create()->id]);

    expect(app(NextChapter::class)->for($v1, null, null)->readable)->toBeFalse();
});

test('the legal pages say guests read without an account and their position stays in the browser', function () {
    foreach (['legal.terms', 'legal.privacy'] as $route) {
        $this->get(route($route))->assertOk()->assertSee('reading position is stored only in your browser');
    }

    $this->get(route('legal.privacy'))->assertSee('bookflix.guest.progress.');
});

test('a guest\'s reader page asks for its addresses again through Livewire, bound to the same session', function () {
    $source = comicSource('manga', 3);

    $urls = Livewire::test('pages::reader.show', ['slug' => $source->media->slug])->instance()->pageUrls(1, 2);

    expect($urls)->toHaveCount(2)->each->toContain('guest=');
    ($this->asGuest)()->get($urls[2])->assertOk();
});

test('the formats a guest reads are the hosted ones: a PDF too', function () {
    $source = pdfSource();

    expect($source->format)->toBe(ContentFormat::Pdf);
    ($this->asGuest)()->get(ContentUrl::for(null, $source))->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

test('a guest reads a book licensed worldwide, until the licence ends (D2-25)', function () {
    $source = guestCase('licensed');
    licenseFor($source->media, ['worldwide' => true, 'ends_on' => today()]);

    $page = $this->get(route('reader.show', $source->media->slug))->assertOk()->assertSee('data-guest="1"', false);
    preg_match('/data-stream-url="([^"]+)"/', $page->getContent(), $match);
    ($this->asGuest)()->get(html_entity_decode($match[1]))->assertOk();

    $this->travelTo(today()->addDay()->startOfDay());
    $this->get(route('reader.show', $source->media->slug))->assertRedirect(route('login'));
});
