<?php

use App\Models\Collection;
use App\Models\ExternalReview;
use App\Models\LibraryEntry;
use App\Models\Media;
use App\Models\Profile;
use App\Models\Rating;
use App\Models\Report;
use App\Models\Review;
use App\Models\User;
use App\Models\UserInteraction;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

/*
 * Public story pages (D2-25, P6-R5): a guest reads a story page with no way to change anything, sees no reader by name, records nothing and is
 * throttled per address. A signed-in admin is still sent to the admin side, and an unverified account to verify its email.
 */

test('a guest gets a normal story page and a signed-in admin is still sent to admin', function () {
    $media = fullMedia();

    $this->get(route('stories.show', $media->slug))->assertOk()->assertSee('Dune')->assertSee('Frank Herbert');
    $this->actingAs(User::factory()->admin()->create())->get(route('stories.show', $media->slug))->assertRedirect(route('admin.index'));
});

test('an account that has not verified its email is sent to verify it, as before the page was public', function () {
    $this->actingAs(User::factory()->unverified()->create())->get(route('stories.show', fullMedia()->slug))->assertRedirect(route('verification.notice'));
});

test('a mature story is gated for a guest and a prohibited one is a 404 for everyone', function () {
    $html = $this->get(route('stories.show', matureStory()->slug))->assertForbidden()->assertDontSee('Erotic Tale')->assertSee('This title is for adult readers')->getContent();

    // A guest cannot open settings, so the gate offers sign-in instead.
    expect(htmlQuery($html, '//a[@data-test="gated-sign-in"][@href="'.route('login').'"]')->length)->toBe(1)
        ->and($html)->not->toContain(route('settings.edit').'#privacy');

    $prohibited = Media::factory()->create(['title' => 'Plain Title', 'description' => 'A lolicon story.']);
    $this->get(route('stories.show', $prohibited->slug))->assertNotFound();
    $this->actingAs(User::factory()->create())->get(route('stories.show', $prohibited->slug))->assertNotFound();
});

test('the guest page has no library controls and offers sign in instead', function () {
    $html = $this->get(route('stories.show', fullMedia()->slug))->assertOk()->getContent();

    expect(htmlQuery($html, '//*[@data-library-controls]')->length)->toBe(0)
        ->and(htmlQuery($html, '//a[@data-test="guest-sign-in"][@href="'.route('login').'"][normalize-space()="Sign in to add to your library"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-test="read-action"]')->length)->toBe(0)
        ->and($html)->not->toContain('Why this');
});

test('a reader still gets the library controls and no sign-in prompt', function () {
    $html = $this->actingAs(User::factory()->create())->get(route('stories.show', fullMedia()->slug))->assertOk()->getContent();

    expect(htmlQuery($html, '//*[@data-library-controls]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-test="guest-sign-in"]')->length)->toBe(0);
});

test('a guest view records no interaction, queues nothing and calls no outside service', function () {
    Queue::fake();
    Http::fake();
    $media = fullMedia();

    $this->get(route('stories.show', $media->slug))->assertOk();
    Livewire::test('story-reviews', ['mediaId' => $media->id])->assertOk();

    expect(UserInteraction::query()->count())->toBe(0);
    Queue::assertNothingPushed();
    Http::assertNothingSent();
});

test('reviews are readable by a guest under a neutral name; a reader still sees names', function () {
    $media = fullMedia();
    $author = User::factory()->create(['name' => 'Rosalind Reviewer']);
    Profile::query()->updateOrCreate(['user_id' => $author->id], ['headline' => 'Reads at night']);
    Review::factory()->for($media)->for($author)->create(['body' => 'A patient and strange book.']);

    $guest = Livewire::test('story-reviews', ['mediaId' => $media->id])->html();

    expect($guest)->toContain('A patient and strange book.')->toContain('A Bookflix reader')
        ->not->toContain('Rosalind Reviewer')->not->toContain('Reads at night')->not->toContain('Post review');

    $reader = Livewire::actingAs(User::factory()->create())->test('story-reviews', ['mediaId' => $media->id])->html();

    expect($reader)->toContain('Rosalind Reviewer')->toContain('Reads at night')->not->toContain('A Bookflix reader');
});

test('every write action on the story page refuses a guest and changes nothing', function (string $component, string $method, array $params, array $set) {
    $media = fullMedia();
    $other = Review::factory()->for($media)->create();
    $outside = ExternalReview::factory()->create(['media_id' => $media->id]);
    $mount = $component === 'library-controls' ? ['media' => $media] : ['mediaId' => $media->id];
    $params = array_map(fn ($param) => match ($param) {
        ':review' => $other->id, ':outside' => $outside->id, default => $param
    }, $params);
    $before = [Review::query()->count(), Report::query()->count(), LibraryEntry::query()->count(), Rating::query()->count(), Collection::query()->count()];

    Livewire::test($component, $mount)->set($set)->call($method, ...$params)->assertForbidden();

    expect([Review::query()->count(), Report::query()->count(), LibraryEntry::query()->count(), Rating::query()->count(), Collection::query()->count()])->toBe($before);
})->with([
    'add' => ['library-controls', 'add', [], []],
    'set status' => ['library-controls', 'setStatus', ['reading'], []],
    'favorite' => ['library-controls', 'toggleFavorite', [], []],
    'remove' => ['library-controls', 'remove', [], []],
    'log progress' => ['library-controls', 'logProgress', [], ['percent' => 50]],
    'rate' => ['library-controls', 'saveRating', [], ['rating' => 8]],
    'clear rating' => ['library-controls', 'clearRating', [], []],
    'toggle collection' => ['library-controls', 'toggleCollection', [1], []],
    'new collection' => ['library-controls', 'createCollection', [], ['newCollection' => 'Mine']],
    'post review' => ['story-reviews', 'save', [], ['body' => 'Guests should not post this.']],
    'edit review' => ['story-reviews', 'edit', [], []],
    'delete review' => ['story-reviews', 'delete', [], []],
    'open report' => ['story-reviews', 'openReport', ['review', ':review'], []],
    'send report' => ['story-reviews', 'sendReport', [], ['reason' => 'spam']],
    'open outside report' => ['story-reviews', 'openReport', ['external_review', ':outside'], []],
]);

test('an unverified account cannot post or report a review either', function (string $method, array $set) {
    $media = fullMedia();

    Livewire::actingAs(User::factory()->unverified()->create())->test('story-reviews', ['mediaId' => $media->id])->set($set)->call($method)->assertForbidden();

    expect(Review::query()->count())->toBe(0)->and(Report::query()->count())->toBe(0);
})->with([
    'post' => ['save', ['body' => 'Not yet.']],
    'report' => ['sendReport', ['reason' => 'spam']],
]);

test('the read-only actions still work for a guest', function () {
    $media = fullMedia();
    Review::factory()->for($media)->count(12)->create();

    Livewire::test('story-reviews', ['mediaId' => $media->id])->call('showMoreReaders')->assertOk()->call('showMoreOutside')->assertOk()->call('cancelEdit')->assertOk();
});

test('robots.txt allows the story pages', function () {
    expect(file_get_contents(public_path('robots.txt')))->not->toContain('/stories');
});

test('guests are throttled to 120 story views a minute per address; readers are not', function () {
    $slug = fullMedia()->slug;
    RateLimiter::clear('story-guest');

    foreach (range(1, 120) as $view) {
        $this->get(route('stories.show', $slug))->assertOk();
    }

    $this->get(route('stories.show', $slug))->assertStatus(429);
    $this->actingAs(User::factory()->create())->get(route('stories.show', $slug))->assertOk();
});

test('a guest gets the two ways in instead of the reader navigation, search and account menu (P6-R15)', function () {
    $slug = fullMedia()->slug;
    $html = $this->get(route('stories.show', $slug))->assertOk()->getContent();

    expect(htmlQuery($html, '//*[@data-test="guest-header-actions"]//a[@href="'.route('login').'"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-test="guest-header-actions"]//a[@href="'.route('register').'"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//a[@data-test="logo"][@href="'.route('landing').'"]')->length)->toBe(1)
        ->and(primaryNavs($html))->toBe(['header' => '', 'bottom' => ''])
        ->and($html)->not->toContain('data-test="sidebar-menu-button"')->not->toContain('aria-keyshortcuts="Control+K Meta+K"');

    $reader = $this->actingAs(User::factory()->create())->get(route('stories.show', $slug))->getContent();

    expect(htmlQuery($reader, '//*[@data-test="guest-header-actions"]')->length)->toBe(0)
        ->and(primaryNavs($reader)['header'])->not->toBe('');
});
