<?php

use App\Models\Media;
use App\Models\User;
use Database\Seeders\DeweySeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
 * Bookflix's own error pages (Task 6.3): 403, 404, 419, 429, 500 and 503 render in the site's look for a guest and a reader, each with a way
 * home, and with no session, sign-in or database state (P6-R1), so they still render when the database is what failed. Only the 404 runs a
 * query, for its shelves, and leaves them out if it fails (P6-R2).
 */

beforeEach(function () {
    config(['app.debug' => false]);   // debug renders Laravel's own page instead of ours

    Route::middleware('web')->group(function () {
        Route::get('/__abort/{status}', fn (int $status) => abort($status))->whereNumber('status');
        Route::get('/__retry', fn () => abort(429, '', ['Retry-After' => 30]));
        Route::get('/__boom', fn () => throw new RuntimeException('boom'));
        Route::get('/__down', fn () => throw new PDOException('connection refused'));
    });
});

dataset('errors', [
    403 => [403, "You can't open this page", 'Access denied'],
    404 => [404, "We can't find that page", 'Page not found'],
    419 => [419, 'This page has expired', 'Page expired'],
    429 => [429, 'Too many requests', 'Too many requests'],
    500 => [500, 'Something went wrong on our side', 'Something went wrong'],
    503 => [503, 'Bookflix is briefly unavailable', 'Briefly unavailable'],
]);

test('each error page renders for a guest and a signed-in reader with a way home', function (int $status, string $heading, string $title) {
    foreach ([null, User::factory()->create()] as $user) {
        $user && $this->actingAs($user);
        $html = $this->get("/__abort/{$status}")->assertStatus($status)->getContent();

        expect(htmlQuery($html, '//h1')->item(0)?->textContent)->toBe($heading)
            ->and(htmlQuery($html, '//title')->item(0)?->textContent)->toBe("{$title} | Bookflix")
            ->and(htmlQuery($html, '//a[@data-test="error-home"][@href="'.route('landing').'"]')->length)->toBe(1)
            ->and(htmlQuery($html, '//a[@data-test="logo"][@href="'.route('landing').'"]')->length)->toBe(1)
            ->and(htmlQuery($html, '//main[@id="main"]')->length)->toBe(1)
            ->and(htmlQuery($html, '//meta[@name="robots"][@content="noindex"]')->length)->toBe(1)
            ->and(htmlQuery($html, '//*[@data-test="error-code"]')->item(0)?->textContent)->toBe("Error {$status}")
            ->and($html)->not->toContain('data-test="sidebar-menu-button"');
    }
})->with('errors');

test('429 says how long to wait when the response says so, and a minute when it does not', function () {
    $this->get('/__retry')->assertStatus(429)->assertSee('Wait about 30 seconds, then try again.');
    $this->get('/__abort/429')->assertStatus(429)->assertSee('Wait about 60 seconds, then try again.');
});

test('a real throttle answers with the 429 page', function () {
    $slug = fullMedia()->slug;

    foreach (range(1, 120) as $view) {
        $this->get(route('stories.show', $slug));
    }

    $this->get(route('stories.show', $slug))->assertStatus(429)->assertSee('Too many requests')->assertSee('seconds, then try again.');
});

test('403, 419, 429, 500 and 503 render without a single database query', function (string $uri, int $status) {
    $user = User::factory()->create();
    $this->actingAs($user);
    DB::beforeExecuting(fn () => throw new LogicException('an error page ran a query'));

    $this->get($uri)->assertStatus($status)->assertSee('Go home');
})->with([
    'exception' => ['/__boom', 500],
    'database down' => ['/__down', 500],
    'maintenance' => ['/__abort/503', 503],
    'forbidden' => ['/__abort/403', 403],
    'expired' => ['/__abort/419', 419],
    'throttled' => ['/__abort/429', 429],
]);

test('an unknown address is a styled 404 for a guest, with search and a home link', function () {
    $html = $this->get('/no-such-page')->assertNotFound()->assertSee("We can't find that page")->getContent();

    expect(htmlQuery($html, '//form[@method="get"][@role="search"][@action="'.route('search').'"]//input[@name="q"][@id="error-search-q"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//label[@for="error-search-q"][normalize-space()="Search the library"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//a[@data-test="error-home"][@href="'.route('landing').'"]')->length)->toBe(1);
});

test('a missing story slug is a styled 404 for a guest and a signed-in reader', function () {
    $this->get(route('stories.show', 'no-such-story'))->assertNotFound()->assertSee("We can't find that page");
    $this->actingAs(User::factory()->create())->get(route('stories.show', 'no-such-story'))->assertNotFound()->assertSee("We can't find that page");
});

test('the 404 shelves come from a real query and never count mature titles for a guest', function () {
    $this->seed(DeweySeeder::class);
    classified(Media::factory()->create(), '813');
    classified(matureStory(), '813');

    $html = $this->get('/no-such-page')->assertNotFound()->getContent();

    expect(htmlQuery($html, '//section[@aria-labelledby="popular-shelves"]//a[@href="'.route('explore.show', '800').'"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//section[@aria-labelledby="popular-shelves"]//a[@href="'.route('explore.show', '800').'"]')->item(0)->textContent)->toContain('1 story');
});

test('the 404 leaves the shelves out on an empty catalogue', function () {
    $this->get('/no-such-page')->assertNotFound()->assertDontSee('Popular shelves');
});

test('the 404 still renders when the shelf query fails', function () {
    $this->seed(DeweySeeder::class);
    classified(Media::factory()->create(), '813');
    DB::beforeExecuting(fn () => throw new PDOException('down'));

    $this->get('/no-such-page')->assertNotFound()->assertSee("We can't find that page")->assertDontSee('Popular shelves');
});

test('JSON callers keep getting JSON', function () {
    $this->getJson('/__abort/404')->assertNotFound()->assertJsonStructure(['message']);
    $this->getJson('/__boom')->assertStatus(500)->assertJsonStructure(['message']);
});
