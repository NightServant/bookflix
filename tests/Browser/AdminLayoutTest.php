<?php

use App\Models\Collection;
use App\Models\ContentSource;
use App\Models\DuplicateCandidate;
use App\Models\IngestionRun;
use App\Models\Media;
use App\Models\MlJobRun;
use App\Models\ModelVersion;
use App\Models\Report;
use App\Models\Review;
use App\Models\User;
use Database\Seeders\DeweySeeder;
use Illuminate\Support\Facades\Http;

/*
 * The admin pages' layout in a real browser (A4, P5-R6), at a phone, a tablet, a small laptop and a laptop: nothing scrolls sideways, even
 * with the longest names, titles and emails the data allows; the chart sits beside the figures from 1024px and under them on a phone; tables
 * become labelled cards under 768px; and a long title keeps to one line with its full text in its tooltip.
 */

dataset('admin viewports', [
    '375' => [375, 812],
    '768' => [768, 1024],
    '1024' => [1024, 768],
    '1280' => [1280, 800],
]);

dataset('admin paths', [
    '/admin', '/admin/media', '/admin/content', '/admin/staff-picks', '/admin/duplicates', '/admin/classifications',
    '/admin/providers', '/admin/models', '/admin/users', '/admin/reports', '/admin/settings',
]);

beforeEach(function () {
    Http::fake(['*/health' => Http::response(['status' => 'ok'])]);
    $this->seed(DeweySeeder::class);

    $this->actingAs(User::factory()->admin()->create(['name' => str_repeat('N', 60)]));
    User::factory()->create(['email' => str_repeat('a', 60).'@example.test', 'name' => str_repeat('Longname', 8)]);
    User::factory()->count(11)->create();

    // 80 characters with no space to break at.
    $long = Media::factory()->create(['title' => str_repeat('Supercalifragilistic', 4)]);
    Media::factory()->count(11)->create();

    DuplicateCandidate::factory()->count(11)->create();
    DuplicateCandidate::factory()->create(['media_id' => $long->id]);
    classified(Media::factory()->count(11)->create(), '813', status: 'pending');
    classified($long, '500', status: 'pending');
    ContentSource::factory()->count(11)->create();
    ContentSource::factory()->create(['media_id' => $long->id, 'license' => str_repeat('Licence', 30)]);
    Collection::factory()->editorial()->count(12)->create(['name' => str_repeat('Pick', 25)]);
    IngestionRun::factory()->count(11)->create();
    IngestionRun::factory()->create(['error' => str_repeat('Timeout', 40), 'counts' => ['fetched' => 1, 'failed' => 1, 'failed_ids' => [['id' => str_repeat('OL', 40), 'error' => str_repeat('Bad', 40)]]]]);
    ModelVersion::factory()->count(12)->create();
    MlJobRun::factory()->count(11)->create();
    MlJobRun::factory()->create(['status' => 'failed', 'error' => str_repeat('Boom', 50)]);
    Review::factory()->count(11)->create()->each(fn (Review $review) => Report::factory()->of($review)->create());
    Report::factory()->of(Review::factory()->create(['body' => str_repeat('Unbroken', 40)]))->create(['details' => str_repeat('Note', 50)]);
});

test('no admin page scrolls sideways', function (string $path, int $width, int $height) {
    visit($path, ['viewport' => ['width' => $width, 'height' => $height]])->wait(1)
        ->assertNoJavaScriptErrors()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
})->with('admin paths', 'admin viewports');

test('the chart sits beside the figures from 1024 and under them on a phone, and the tables become labelled cards under 768', function () {
    $chart = 'document.querySelector("[data-test=admin-chart]").getBoundingClientRect()';
    $stats = 'document.querySelector("[data-test=admin-stats]").getBoundingClientRect()';

    visit('/admin/users', ['viewport' => ['width' => 1280, 'height' => 800]])->wait(2)
        ->assertScript('document.querySelector("[data-test=admin-chart] canvas").width > 0', true)
        ->assertScript("{$chart}.left >= {$stats}.right - 1", true)
        ->assertScript('getComputedStyle(document.querySelector(".admin-table thead")).display !== "none"', true);

    visit('/admin/users', ['viewport' => ['width' => 375, 'height' => 812]])->wait(2)
        ->assertScript("{$chart}.top >= {$stats}.bottom - 1", true)
        ->assertScript('getComputedStyle(document.querySelector(".admin-table thead")).display', 'none')
        ->assertScript('[...document.querySelectorAll(".admin-table td")].every((td) => td.hasAttribute("data-label") || td.hasAttribute("colspan"))', true)
        ->assertScript('getComputedStyle(document.querySelector(".admin-table td[data-label=Email]"), "::before").content', '"Email"');
});

test('a long title keeps to one line with its full text in its tooltip', function () {
    $title = '.admin-truncate[title^=Supercali]';

    visit('/admin/media?q=Supercali', ['viewport' => ['width' => 1280, 'height' => 800]])->wait(1)
        ->assertScript("document.querySelector('{$title}').scrollWidth > document.querySelector('{$title}').clientWidth", true)
        ->assertScript("getComputedStyle(document.querySelector('{$title}')).textOverflow", 'ellipsis');
});
