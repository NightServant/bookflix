<?php

use App\Models\Media;
use Database\Seeders\DeweySeeder;

/*
 * The 404 in a browser (Task 6.3): it fits a phone and a laptop with no sideways scroll, its search field is labelled and focusable, and it
 * passes the axe checks the other pages do.
 */

test('the 404 fits a phone and a laptop, with its search and shelves', function (int $width, int $height) {
    (new DeweySeeder)->run();
    classified(Media::factory()->create(), '813');

    visit('/no-such-page', ['viewport' => ['width' => $width, 'height' => $height], 'reducedMotion' => 'reduce'])
        ->assertSee("We can't find that page")
        ->assertSee('Popular shelves')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertScript("document.querySelector('#error-search-q').labels.length", 1)
        ->assertScript("document.querySelector('[data-test=error-home]').getBoundingClientRect().height >= 44", true)
        ->assertNoAccessibilityIssues();
})->with([
    'phone' => [375, 667],
    'laptop' => [1280, 800],
]);
