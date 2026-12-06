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

test('the chart sits beside the figures from 1536 at their height, under them on laptops (one row of cards from 1280, one card a row on a phone), and the tables become labelled cards under 768', function () {
    $chart = 'document.querySelector("[data-test=admin-chart]").getBoundingClientRect()';
    $stats = 'document.querySelector("[data-test=admin-stats]").getBoundingClientRect()';
    $cards = '[...document.querySelectorAll("[data-test=admin-stats] > [data-test=stat-card]")].map((card) => card.getBoundingClientRect())';
    $oneRow = "{$cards}.every((card, i, all) => Math.abs(card.top - all[0].top) < 1 && Math.abs(card.height - all[0].height) < 1)";

    visit('/admin/users', ['viewport' => ['width' => 1536, 'height' => 900]])->wait(2)
        ->assertScript('document.querySelector("[data-test=admin-chart] canvas").width > 0', true)
        ->assertScript("{$chart}.left >= {$stats}.right - 1", true)
        ->assertScript("Math.abs({$chart}.height - {$stats}.height) < 1 && Math.abs({$chart}.top - {$stats}.top) < 1", true)
        ->assertScript('getComputedStyle(document.querySelector(".admin-table thead")).display !== "none"', true);

    // Two cards beside the chart stack, one a row, at the chart's height (not two tall columns).
    visit('/admin/media', ['viewport' => ['width' => 1536, 'height' => 900]])->wait(2)
        ->assertScript("{$cards}.length", 2)
        ->assertScript("(([a, b]) => Math.abs(a.left - b.left) < 1 && b.top >= a.bottom - 1 && Math.abs(a.width - {$stats}.width) < 1)({$cards})", true)
        ->assertScript("Math.abs({$chart}.height - {$stats}.height) < 1", true);

    visit('/admin/users', ['viewport' => ['width' => 1280, 'height' => 800]])->wait(2)
        ->assertScript("{$chart}.top >= {$stats}.bottom - 1", true)
        ->assertScript($oneRow, true)
        ->assertScript("{$cards}.length", 4);

    visit('/admin/users', ['viewport' => ['width' => 1024, 'height' => 800]])->wait(2)
        ->assertScript("{$chart}.top >= {$stats}.bottom - 1", true)
        ->assertScript("{$cards}.every((card, i, all) => Math.abs(card.height - all[0].height) < 1 && Math.abs(card.top - all[i - i % 2].top) < 1)", true);

    visit('/admin/users', ['viewport' => ['width' => 375, 'height' => 812]])->wait(2)
        ->assertScript("{$chart}.top >= {$stats}.bottom - 1", true)
        ->assertScript("{$cards}.every((card) => Math.abs(card.left - {$stats}.left) < 1 && Math.abs(card.width - {$stats}.width) < 1)", true)
        ->assertScript('getComputedStyle(document.querySelector(".admin-table thead")).display', 'none')
        ->assertScript('[...document.querySelectorAll(".admin-table td")].every((td) => td.hasAttribute("data-label") || td.hasAttribute("colspan"))', true)
        ->assertScript('getComputedStyle(document.querySelector(".admin-table td[data-label=Email]"), "::before").content', '"Email"');
});

test('the toolbar keeps search and the dropdowns on its first row from the left, and the status tabs under them (P5-R41)', function (int $width) {
    $search = 'document.querySelector("[data-test=admin-search]").getBoundingClientRect()';
    $first = 'document.querySelector("[data-test=admin-filters] select").getBoundingClientRect()';
    $tabs = 'document.querySelector("[data-test=admin-toolbar-tabs] nav").getBoundingClientRect()';

    foreach (['/admin/reports', '/admin/providers', '/admin/users'] as $path) {
        visit($path, ['viewport' => ['width' => $width, 'height' => 800]])->wait(1)
            ->assertScript("Math.abs({$first}.top - {$search}.top) < 8 && {$first}.left >= {$search}.right - 1", true)
            ->assertScript("{$tabs}.top >= {$search}.bottom - 1 && {$tabs}.top >= {$first}.bottom - 1", true)
            ->assertScript("Math.abs({$tabs}.left - {$search}.left) < 1", true);
    }
})->with([1024, 1280, 1400]);

test('every figure is larger than before and a one-word figure stays whole on one line (P5-R40)', function (string $path, int $width, int $height) {
    // The latest run succeeded, so the Sync page's "Last sync" figure is the long word "Succeeded".
    IngestionRun::factory()->create(['started_at' => now()]);

    $values = '[...document.querySelectorAll("[data-test=stat-value]")]';

    visit($path, ['viewport' => ['width' => $width, 'height' => $height]])->wait(1)
        ->assertScript("{$values}.length > 0", true)
        ->assertScript("{$values}.every((value) => parseFloat(getComputedStyle(value).fontSize) > 30)", true)
        ->assertScript("{$values}.every((value) => value.scrollWidth <= value.clientWidth)", true)
        ->assertScript("{$values}.filter((value) => ! value.textContent.trim().includes(' ')).every((value) => value.getBoundingClientRect().height < parseFloat(getComputedStyle(value).fontSize) * 1.6)", true);
})->with(['/admin', '/admin/providers', '/admin/users', '/admin/models'])->with([
    '375' => [375, 812],
    '1024' => [1024, 768],
    '1280' => [1280, 800],
    '1400' => [1400, 900],
    '1536' => [1536, 900],
]);

test('a long title keeps to one line with its full text in its tooltip', function () {
    $title = '.admin-truncate[title^=Supercali]';

    visit('/admin/media?q=Supercali', ['viewport' => ['width' => 1280, 'height' => 800]])->wait(1)
        ->assertScript("document.querySelector('{$title}').scrollWidth > document.querySelector('{$title}').clientWidth", true)
        ->assertScript("getComputedStyle(document.querySelector('{$title}')).textOverflow", 'ellipsis');
});
