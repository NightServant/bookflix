<?php

use App\Models\Genre;
use App\Models\Media;
use App\Models\User;
use Database\Seeders\DeweySeeder;

/*
 * Motion in a real browser (Masterplan 2, Phase 10): what moves is short and on the tokens, and under prefers-reduced-motion nothing moves at all.
 * The tokens and the source rules are in tests/Unit/MotionTokensTest.php.
 */

beforeEach(function () {
    (new DeweySeeder)->run();

    $genre = Genre::factory()->create(['name' => 'Action', 'slug' => 'action']);
    $this->stories = Media::factory()->manga()->count(9)->sequence(fn ($sequence) => [
        'title' => 'Panel Tale '.($sequence->index + 1),
        'cover_url' => '/favicon.svg',
        'ratings_count' => 100 - $sequence->index,
        'popularity_score' => 1 - $sequence->index / 100,
        'published_on' => now()->subDays($sequence->index + 1),
    ])->create();
    $this->stories->each(fn (Media $story) => $story->genres()->attach($genre));
    classified($this->stories, '813');

    $this->reader = User::factory()->create();
    $this->desktop = ['viewport' => ['width' => 1440, 'height' => 900]];
    $this->phone = ['viewport' => ['width' => 375, 'height' => 812]];
    $this->still = $this->desktop + ['reducedMotion' => 'reduce'];
    // How many elements (their ::before and ::after included) have a transition longer than `n` seconds.
    $this->longer = fn (float $seconds): string => "Array.from(document.querySelectorAll('*')).flatMap((el) => [null, '::before', '::after'].flatMap((part) => getComputedStyle(el, part).transitionDuration.split(',').map(parseFloat))).filter((s) => s > {$seconds}).length";
});

/** Opens Home as the reader, or the landing page as a guest. */
function motionPage(string $name, array $options)
{
    if ($name !== 'landing') {
        test()->actingAs(test()->reader);
    }

    return visit(route($name, absolute: false), $options)->wait(1);
}

test('nothing a page animates runs longer than 350ms', function (string $name) {
    motionPage($name, $this->desktop)
        ->assertScript(($this->longer)(0.35), 0)
        ->assertNoJavaScriptErrors();
})->with(['landing', 'home']);

test('under reduced motion every transition is instant and no animation runs', function (string $name) {
    motionPage($name, $this->still)
        ->assertScript(($this->longer)(0), 0)
        ->assertScript('document.getAnimations().filter((animation) => animation.playState === "running").length', 0)
        ->assertNoJavaScriptErrors();
})->with(['landing', 'home']);

/** Names the first cover tile of the page `#tile` and brings it to the middle of the window. */
function firstTile($page)
{
    $page->script('(() => { const tile = document.querySelector("a.group[href*=\'/stories/\']:has([data-cover-frame])"); tile.id = "tile"; tile.scrollIntoView({ block: "center" }); })()');

    return $page->wait(0.4);
}

test('a cover grows to 1.04 for the mouse and for the keyboard, with a border step and a ring', function () {
    $scale = 'new DOMMatrix(getComputedStyle(document.querySelector("#tile img")).transform).a.toFixed(3)';
    $border = 'getComputedStyle(document.querySelector("#tile [data-cover-frame]"), "::after").borderTopColor';

    firstTile(motionPage('home', $this->desktop))
        ->assertScript($scale, '1.000')
        ->assertScript($border, 'rgba(0, 0, 0, 0)')
        ->hover('#tile')->wait(0.4)
        ->assertScript($scale, '1.040')
        ->assertScript($border, 'rgb(179, 179, 179)');

    // A key press first, so the browser counts the focus as the keyboard's.
    $page = firstTile(motionPage('home', $this->desktop)->keys(':root', 'Tab'));
    $page->script('document.querySelector("#tile").focus()');
    $page->wait(0.4)
        ->assertScript($scale, '1.040')
        ->assertScript($border, 'rgb(179, 179, 179)')
        ->assertScript('getComputedStyle(document.activeElement).boxShadow.includes("64, 97, 231")', true);
});

test('only transform, opacity and colour change on the parts that answer a pointer', function () {
    $parts = 'Array.from(document.querySelectorAll(".press, .lift, [data-cover-frame]"))';
    // Tailwind's transition-colors names every colour property there is, the fill, the stroke and the gradient stops among them.
    $moving = "{$parts}.flatMap((el) => [null, '::after'].flatMap((part) => getComputedStyle(el, part).transitionProperty.split(', '))).filter((name) => ! /^(all|none|transform|opacity|fill|stroke|.*color|--tw-gradient-.*)$/.test(name))";

    motionPage('home', $this->desktop)
        ->assertScript("{$parts}.length > 3", true)
        ->assertScript("{$moving}.join()", '')
        ->assertScript('Array.from(document.querySelectorAll(".press, .lift")).every((el) => getComputedStyle(el).transitionProperty !== "all")', true)
        ->assertScript('document.querySelectorAll("[data-flux-button].press").length > 0', true);
});

test('a touch screen shows the tile menu without a hover', function () {
    [$this->reader] = richReader();

    // A tablet: wide enough that only the coarse pointer, not the width, can be the reason.
    motionPage('home', ['viewport' => ['width' => 1024, 'height' => 1366], 'hasTouch' => true, 'isMobile' => true])
        ->assertScript('Array.from(document.querySelectorAll("[data-tile-menu]")).length > 0', true)
        ->assertScript('Array.from(document.querySelectorAll("[data-tile-menu]")).every((el) => getComputedStyle(el).opacity === "1")', true);
});

test('under reduced motion a cover stays the size it is', function () {
    firstTile(motionPage('home', $this->still))
        ->hover('#tile')->wait(0.3)
        ->assertScript('getComputedStyle(document.querySelector("#tile img")).transform', 'none');
});
