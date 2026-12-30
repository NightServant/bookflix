<?php

use App\Models\Collection;
use App\Models\ContentLicense;
use App\Models\ContentSource;
use App\Models\CreatorApplication;
use App\Models\DuplicateCandidate;
use App\Models\IngestionRun;
use App\Models\Media;
use App\Models\ModelVersion;
use App\Models\Report;
use App\Models\Review;
use App\Models\User;
use Database\Seeders\DeweySeeder;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/*
 * The shared admin table pattern (A4), page by page: figures (stat cards and one chart) over a table whose every cell is labelled for the
 * phone layout, and buttons from the four admin variants with no native confirm.
 */

/**
 * Twelve rows of what the page lists, so it has a full first page and a second one.
 */
function seedAdminPage(string $component): void
{
    match ($component) {
        'pages::admin.duplicates.index' => DuplicateCandidate::factory()->count(12)->create(),
        'pages::admin.classifications.index' => (function () {
            test()->seed(DeweySeeder::class);
            classified(Media::factory()->count(12)->create(), '813', status: 'pending');
        })(),
        'pages::admin.media.index' => Media::factory()->count(12)->create(),
        'pages::admin.content.index' => ContentSource::factory()->count(12)->create(),
        'pages::admin.staff-picks.index' => Collection::factory()->editorial()->count(12)->create(['user_id' => User::factory()->admin()]),
        'pages::admin.applications.index' => CreatorApplication::factory()->count(12)->create(),
        'pages::admin.licenses.index' => ContentLicense::factory()->count(12)->create(),
        'pages::admin.providers.index' => IngestionRun::factory()->count(12)->create(),
        'pages::admin.models.index' => (function () {
            Http::fake(['*/health' => Http::response(['status' => 'ok'])]);
            ModelVersion::factory()->count(12)->create();
        })(),
        'pages::admin.users.index' => User::factory()->count(12)->create(),
        'pages::admin.moderation.index' => Review::factory()->count(12)->create()->each(fn (Review $review) => Report::factory()->of($review)->create()),
    };
}

dataset('table pages', [
    'duplicates' => ['pages::admin.duplicates.index'],
    'classification' => ['pages::admin.classifications.index'],
    'media' => ['pages::admin.media.index'],
    'reading files' => ['pages::admin.content.index'],
    'staff picks' => ['pages::admin.staff-picks.index'],
    'applications' => ['pages::admin.applications.index'],
    'licences' => ['pages::admin.licenses.index'],
    'sync' => ['pages::admin.providers.index'],
    'models' => ['pages::admin.models.index'],
    'users' => ['pages::admin.users.index'],
    'reports' => ['pages::admin.moderation.index'],
]);

test('every admin table page has stat cards, one chart card, a search and data-labelled cells', function (string $component) {
    seedAdminPage($component);
    $this->actingAs(User::factory()->admin()->create());

    $html = Livewire::test($component)->html();
    $table = '//*[contains(concat(" ", normalize-space(@class), " "), " admin-table ")]';

    expect(htmlQuery($html, '//*[@data-test="stat-card"]')->length)->toBeGreaterThanOrEqual(2)
        ->and(htmlQuery($html, '//*[@data-test="admin-chart"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//input[@data-test="admin-search"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-test="admin-table-count"]')->length)->toBe(1)
        ->and(htmlQuery($html, $table.'//td')->length)->toBeGreaterThan(0)
        ->and(htmlQuery($html, $table.'//td[not(@data-label) and not(@colspan)]')->length)->toBe(0);
})->with('table pages');

test('every admin table page keeps search and its dropdowns on the toolbar\'s first row and its status tabs on a second row (P5-R41)', function (string $component) {
    seedAdminPage($component);
    $this->actingAs(User::factory()->admin()->create());

    $html = Livewire::test($component)->html();
    $main = '//*[@data-test="admin-toolbar-main"]';

    expect(htmlQuery($html, $main.'//input[@data-test="admin-search"]')->length)->toBe(1)
        ->and(htmlQuery($html, $main.'//nav')->length)->toBe(0)
        ->and(htmlQuery($html, '//*[@data-test="admin-filters"][not(ancestor::*[@data-test="admin-toolbar-main"])]')->length)->toBe(0)
        ->and(htmlQuery($html, '//*[@data-test="admin-filters"]//*[contains(@class,"ms-auto")]')->length)->toBe(0)
        ->and(htmlQuery($html, '//select[not(ancestor::*[@data-test="admin-filters"])][@data-test]')->length)->toBe(0)
        ->and(htmlQuery($html, '//*[@data-test="admin-toolbar-tabs"][not(preceding-sibling::*[@data-test="admin-toolbar-main"])]')->length)->toBe(0);
})->with('table pages');

test('admin pages use only the four admin button variants and never the native confirm', function () {
    $pages = [
        ...glob(resource_path('views/pages/admin/⚡*.blade.php')),
        ...glob(resource_path('views/pages/admin/*/⚡*.blade.php')),
        resource_path('views/layouts/admin.blade.php'),
    ];

    expect(count($pages))->toBe(16);

    foreach ($pages as $page) {
        $source = file_get_contents($page);

        expect($source)->not->toContain('<flux:button', $page)
            ->not->toContain('wire:confirm', $page)
            ->not->toContain('variant="light"', $page)
            ->not->toContain("variant='light'", $page);
    }
});

test('every danger button on an admin page leads with a trash or warning icon (D2-26)', function () {
    $pages = [...glob(resource_path('views/pages/admin/⚡*.blade.php')), ...glob(resource_path('views/pages/admin/*/⚡*.blade.php'))];
    $buttons = [];

    foreach ($pages as $page) {
        preg_match_all('/<x-cta\b[^>]*variant="danger"[^>]*>/', (string) file_get_contents($page), $found);
        $buttons = [...$buttons, ...$found[0]];
    }

    expect($buttons)->toHaveCount(3);

    foreach ($buttons as $button) {
        expect($button)->toMatch('/\bicon="(trash|exclamation-triangle)"/');
    }
});
