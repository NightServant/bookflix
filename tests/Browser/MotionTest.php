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
