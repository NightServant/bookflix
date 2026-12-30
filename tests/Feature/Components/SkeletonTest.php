<?php

use App\Models\Media;
use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;

/*
 * Skeletons (Masterplan 2, G): grey blocks in the shape of what is coming, which CSS keeps invisible for the first 300ms (tests/Browser/MotionTest.php
 * measures that). The blocks are for the eye only; a screen reader hears "Loading".
 */

test('a skeleton is decoration beside one spoken "Loading", in token colours', function (string $skeleton) {
    $html = Blade::render($skeleton);

    expect(htmlQuery($html, '//*[@role="status"][contains(@class, "sr-only")][normalize-space()="Loading"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[contains(concat(" ", @class, " "), " skeleton ")]')->length)->toBeGreaterThan(3)
        ->and(htmlQuery($html, '//*[contains(concat(" ", @class, " "), " skeleton ")][not(ancestor-or-self::*[@aria-hidden="true"])]')->length)->toBe(0)
        ->and(htmlQuery($html, '//a | //button | //input')->length)->toBe(0)
        ->and($html)->not->toMatch('/#[0-9a-fA-F]{3,8}\b|rgb\(|animate-pulse|shadow-/');
})->with([
    'shelf' => '<x-skeleton.shelf />',
    'grid' => '<x-skeleton.shelf layout="grid" />',
    'list' => '<x-skeleton.shelf layout="list" />',
    'story' => '<x-skeleton.story />',
    'table' => '<x-skeleton.table />',
    'chart' => '<x-skeleton.chart />',
]);

test('a shelf is six covers in the cover\'s own ratio, and a grid as many as asked', function () {
    $covers = fn (string $html): int => htmlQuery($html, '//*[contains(@class, "aspect-[2/3]")]')->length;

    expect($covers(Blade::render('<x-skeleton.shelf />')))->toBe(6)
        ->and($covers(Blade::render('<x-skeleton.shelf layout="grid" :count="12" />')))->toBe(12);
});

test('a table has eight rows unless told otherwise', function () {
    $rows = fn (string $html): int => htmlQuery($html, '//*[@data-skeleton-row]')->length;

    expect($rows(Blade::render('<x-skeleton.table />')))->toBe(8)
        ->and($rows(Blade::render('<x-skeleton.table rows="3" />')))->toBe(3);
});

test('what is being refreshed keeps its place, and the skeleton lies over it', function () {
    $html = Blade::render('<x-refreshing target="sortBy, search"><p>Rows</p><x-slot:skeleton><x-skeleton.table /></x-slot:skeleton></x-refreshing>');

    expect(htmlQuery($html, '//*[@*[name()="wire:loading.class"]="is-refreshing"][@*[name()="wire:target"]="sortBy, search"]/p[.="Rows"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@*[name()="wire:loading.block"]][@*[name()="wire:target"]="sortBy, search"][contains(@class, "absolute") and contains(@class, "inset-0")]//*[@data-skeleton-row]')->length)->toBe(8)
        // No target: any action of the component. An empty wire:target would match nothing.
        ->and(Blade::render('<x-refreshing>a<x-slot:skeleton>b</x-slot:skeleton></x-refreshing>'))->not->toContain('wire:target');
});

test('only what changes the Library\'s list brings its skeleton, not marking a notice as read', function () {
    $source = (string) file_get_contents(resource_path('views/pages/library/⚡index.blade.php'));
    preg_match('/refreshes = \'([^\']+)\'/', $source, $list);
    $targets = explode(', ', $list[1] ?? '');
    // An action by its name; `$set` and `$toggle` by the property they change.
    preg_match_all('/wire:(?:click="(?:\$(?:set|toggle)\(\')?|model\.live=")(\w+)/', $source, $triggers);

    expect($triggers[1])->toContain('status', 'favorites', 'sort', 'clearFilters')
        ->and(array_values(array_diff([...$triggers[1], 'nextPage', 'previousPage'], $targets)))->toBe([])
        ->and($targets)->not->toContain('markEpisodeNoticesRead')->not->toContain('openedNotice')
        ->and(substr_count($source, '<x-refreshing :target="$refreshes"'))->toBe(2)
        ->and(substr_count($source, '<x-refreshing'))->toBe(2);
});

test('the pages that wait have one: the reviews, Search, the Library, an admin table and an admin chart', function () {
    $reader = User::factory()->create();
    $story = Media::factory()->create();

    $this->actingAs($reader);
    Livewire::withoutLazyLoading();
    expect(Livewire::test('story-reviews', ['mediaId' => $story->id])->instance()->placeholder())->toContain('<x-skeleton.story />');
    $this->get(route('stories.show', $story->slug))->assertOk()->assertSee('data-skeleton="story"', false);
    Livewire::test('pages::search.index')->assertSeeHtml('data-skeleton="grid"');
    Livewire::test('pages::library.index')->assertSeeHtml('data-skeleton="grid"');

    $this->actingAs(User::factory()->admin()->create());
    Livewire::test('pages::admin.users.index')->assertSeeHtml('data-skeleton="table"');
    expect(Blade::render('<x-admin.chart-card title="Readers" :labels="[1]" :datasets="[[\'label\' => \'A\', \'data\' => [1]]]" />'))->toContain('data-skeleton="chart"')->toContain('x-show="! drawn"');
});

test('a row\'s own action does not cover the table: only what changes its rows does', function () {
    $html = Blade::render('<x-admin-table label="Users"><table></table></x-admin-table>');
    $target = htmlQuery($html, '//*[@*[name()="wire:loading.block"]]/@*[name()="wire:target"]')->item(0)?->nodeValue;

    expect(array_map(trim(...), explode(',', (string) $target)))->toContain('search', 'sortBy', 'nextPage', 'previousPage', '$set')
        ->not->toContain('edit', 'save', 'delete');
});

test('every filter of every admin table is in the list the skeleton waits for', function () {
    $targets = array_map(trim(...), explode(',', (string) htmlQuery(Blade::render('<x-admin-table label="Users"></x-admin-table>'), '//*[@*[name()="wire:loading.block"]]/@*[name()="wire:target"]')->item(0)?->nodeValue));
    $bound = collect(glob(resource_path('views/pages/admin/{,*/}*index.blade.php'), GLOB_BRACE))
        ->filter(fn (string $path): bool => str_contains((string) file_get_contents($path), '<x-admin-table '))
        ->flatMap(function (string $path): array {
            preg_match_all('/<flux:(?:select|checkbox)[^>]*wire:model\.live="(\w+)"/', (string) file_get_contents($path), $matches);

            return $matches[1];
        })->unique()->reject(fn (string $name): bool => $name === 'worldwide');

    expect($bound->count())->toBeGreaterThan(5)
        ->and($bound->diff($targets)->values()->all())->toBe([]);
});

test('the bar on top of a page change is in the ink, not Livewire\'s blue', function () {
    expect(config('livewire.navigate.progress_bar_color'))->toBe('var(--color-ink)')
        ->and(file_get_contents(config_path('livewire.php')))->not->toMatch('/#[0-9a-fA-F]{6}\b/');
});
