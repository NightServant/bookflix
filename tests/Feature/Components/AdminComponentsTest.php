<?php

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\ViewErrorBag;

/*
 * The admin table pattern's components (A4, Task 5.1): stat card, chart card, section tabs, toolbar, table footer and the confirm dialog.
 */

test('a stat card shows title, big number and subtext; tone error colours the number', function () {
    $html = renderedComponent('<x-admin.stat-card title="Duplicate pairs" :value="980" subtext="oldest waiting 4 weeks" />');

    expect(htmlQuery($html, '//*[@data-test="stat-card"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-test="stat-card"]//p[@data-test="stat-value"][normalize-space()="980"]')->length)->toBe(1)
        ->and($html)->toContain('Duplicate pairs')->toContain('oldest waiting 4 weeks')->not->toContain('text-red-400')
        ->and(renderedComponent('<x-admin.stat-card title="Last sync" value="Failed" tone="error" />'))->toContain('text-red-400');

    // Sized to its card and never split inside a word (P5-R40).
    $value = htmlQuery($html, '//*[@data-test="stat-card"][contains(@class,"@container")]//p[@data-test="stat-value"]')->item(0)?->getAttribute('class');
    expect($value)->toContain('text-[clamp(1.75rem,18cqi,3rem)]')->toContain('break-normal')->not->toContain('wrap-anywhere');
});

test('a stat card formats a large number and leaves out an empty subtext', function () {
    $html = renderedComponent('<x-admin.stat-card title="Stories" :value="12345" />');

    expect($html)->toContain('12,345')
        ->and(htmlQuery($html, '//*[@data-test="stat-card"]/p')->length)->toBe(2);
});

test('a chart card ships labels and datasets to Alpine and an sr-only table with the same numbers', function () {
    $html = renderedComponent('<x-admin.chart-card title="Found and resolved" type="bar" :labels="[\'Mon\',\'Tue\']" :datasets="[[\'label\' => \'Found\', \'data\' => [3, 0]], [\'label\' => \'Resolved\', \'data\' => [1, 2]]]" />');

    expect($html)->toContain('x-data="adminChart(')->toContain('data-test="admin-chart"')->toContain('wire:ignore')
        ->and(htmlQuery($html, '//div[contains(@class,"sr-only")]/table//tr')->length)->toBe(3)
        ->and(htmlQuery($html, '//div[contains(@class,"sr-only")]/table/caption[normalize-space()="Found and resolved"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//div[contains(@class,"sr-only")]/table//tr[th="Tue"]/td[2][normalize-space()="2"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//div[contains(@class,"sr-only")]/table//th[@scope="col"][1][normalize-space()="Day"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//canvas[@aria-hidden="true"]')->length)->toBe(1);
});

test('a chart of names heads its table with what they are, and the table sits in a visually hidden box so a long name cannot widen the page', function () {
    $html = renderedComponent('<x-admin.chart-card title="Stories per pick" type="bar" :axis="\'Staff pick\'" :labels="[str_repeat(\'Pick\', 25)]" :datasets="[[\'label\' => \'Stories\', \'data\' => [3]]]" />');

    expect(htmlQuery($html, '//div[contains(@class,"sr-only")]/table//th[@scope="col"][1][normalize-space()="Staff pick"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//table[contains(@class,"sr-only")]')->length)->toBe(0)
        ->and(htmlQuery($html, '//div[contains(@class,"sr-only")]/table//th[@scope="row"][normalize-space()="'.str_repeat('Pick', 25).'"]')->length)->toBe(1);
});

test('a chart card names its days as short dates', function () {
    $html = renderedComponent('<x-admin.chart-card title="Sign-ups" :labels="[\'2026-11-24\']" :datasets="[[\'label\' => \'Sign-ups\', \'data\' => [4]]]" />');

    expect(htmlQuery($html, '//table//th[@scope="row"][normalize-space()="Nov 24"]')->length)->toBe(1);
});

test('admin tabs render a labelled nav of links with badges; the current one has aria-current page', function () {
    $html = renderedComponent('<x-admin.tabs :items="$items" />', ['items' => [
        ['label' => 'Duplicates', 'route' => 'admin.duplicates', 'badge' => 3, 'current' => true],
        ['label' => 'Classification', 'route' => 'admin.classifications', 'badge' => 0, 'current' => false],
    ]]);

    expect(htmlQuery($html, '//nav[@aria-label="Section pages"]/a')->length)->toBe(2)
        ->and(htmlQuery($html, '//nav/a[@href="'.route('admin.duplicates').'"][@aria-current="page"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//nav/a[@href="'.route('admin.classifications').'"][@aria-current]')->length)->toBe(0)
        ->and(htmlQuery($html, '//nav/a[1]/span[normalize-space()="3"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//nav/a[2]/span')->length)->toBe(0);
});

test('the toolbar search is a debounced live input bound to the named property', function () {
    view()->share('errors', new ViewErrorBag);

    $html = renderedComponent('<x-admin-toolbar search="search" placeholder="Search names" />');

    expect(htmlQuery($html, '//input[@type="search"][@aria-label="Search names"][@*[name()="wire:model.live.debounce.300ms"]="search"]')->length)->toBe(1);
});

test('the toolbar sits on the page with no card behind it', function () {
    view()->share('errors', new ViewErrorBag);

    $class = htmlQuery(renderedComponent('<x-admin-toolbar search="search" placeholder="Search names" />'), '//body/div')->item(0)?->getAttribute('class');

    expect($class)->toContain('flex')->not->toContain('bg-')->not->toContain('border')->not->toContain('rounded')->not->toMatch('/\bp-\d/');
});

test('the toolbar puts the search and the filters on its first row, from the left, and the slot (the status tabs) on a second row (P5-R41)', function () {
    view()->share('errors', new ViewErrorBag);

    $html = renderedComponent('<x-admin-toolbar search="search" placeholder="Search names"><nav>Tabs</nav><x-slot:filters><select data-test="role"></select></x-slot:filters></x-admin-toolbar>');
    $main = '//body/div/div[1][@data-test="admin-toolbar-main"]';

    expect(htmlQuery($html, $main.'/*[.//input[@data-test="admin-search"]]/following-sibling::div[@data-test="admin-filters"][contains(@class,"justify-start")]/select[@data-test="role"]')->length)->toBe(1)
        ->and(htmlQuery($html, $main.'//nav')->length)->toBe(0)
        ->and(htmlQuery($html, '//body/div/div[2][@data-test="admin-toolbar-tabs"]/nav')->length)->toBe(1)
        ->and(htmlQuery(renderedComponent('<x-admin-toolbar search="search" />'), '//*[@data-test="admin-filters" or @data-test="admin-toolbar-tabs"]')->length)->toBe(0)
        ->and(htmlQuery(renderedComponent('<x-admin-toolbar><nav>Tabs</nav></x-admin-toolbar>'), '//*[@data-test="admin-toolbar-main"]')->length)->toBe(0);
});

test('the figures sit beside the chart only from 1536px, the cards one row from 1280px, and every card is the height of the tallest', function () {
    $html = renderedComponent('<x-admin.figures><x-slot:stats><x-admin.stat-card title="A" :value="1" /><x-admin.stat-card title="B" :value="2" /></x-slot:stats><x-slot:chart><x-admin.chart-card title="C" /></x-slot:chart></x-admin.figures>');
    $outer = htmlQuery($html, '//body/div')->item(0)?->getAttribute('class');
    $stats = htmlQuery($html, '//*[@data-test="admin-stats"]')->item(0)?->getAttribute('class');

    expect($outer)->toContain('2xl:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]')->not->toContain('lg:grid-cols')
        ->and($stats)->toContain('auto-rows-fr')->toContain('xl:flex')->toContain('xl:[&>*]:flex-1')->toContain('2xl:grid')->not->toContain('content-start')->not->toContain('lg:flex')
        ->and($stats)->toContain('grid-cols-1')->toContain('sm:grid-cols-2')->toContain('sm:[&>:nth-child(odd):last-child]:col-span-2')
        ->and($stats)->toContain('2xl:[&:has(>:nth-child(2):last-child)]:grid-cols-1');
});

test('the table footer says which rows are shown, of how many', function () {
    $page = new LengthAwarePaginator(range(1, 10), 43, 10, 2);

    expect(renderedComponent('<x-admin-table label="Users" :paginator="$p" noun="accounts">x</x-admin-table>', ['p' => $page]))
        ->toContain('Showing 11–20 of 43 accounts')->toContain('admin-table')->toContain('data-pager');
});

test('an empty table has no footer line', function () {
    $page = new LengthAwarePaginator([], 0, 10, 1);

    expect(renderedComponent('<x-admin-table label="Users" :paginator="$p" noun="accounts">x</x-admin-table>', ['p' => $page]))->not->toContain('Showing');
});

test('a confirm dialog puts the action behind a Cancel and a danger Confirm and never uses wire:confirm', function () {
    $html = renderedComponent('<x-confirm-dialog name="hide-5" title="Hide this review?" body="It leaves every page." confirm="Hide review" action="hide(5)" />');

    expect(htmlQuery($html, '//*[@data-test="confirm-hide-5"][@*[name()="wire:click"]="hide(5)"]')->length)->toBe(1)
        ->and($html)->toContain('Hide this review?')->toContain('It leaves every page.')->toContain('Cancel')->not->toContain('wire:confirm');
});

test('a danger confirm is the danger button with a trash icon; a non-danger one is secondary with no icon (D2-26)', function () {
    $danger = renderedComponent('<x-confirm-dialog name="hide-5" title="Hide?" confirm="Hide review" action="hide(5)" />');
    $merge = renderedComponent('<x-confirm-dialog name="merge-first-5" title="Merge?" confirm="Keep first" action="merge(5, 1)" :danger="false" />');

    expect(htmlQuery($danger, '//*[@data-test="confirm-hide-5"][contains(@class,"text-red-400!")]/svg[@data-flux-icon]')->length)->toBe(1)
        ->and(htmlQuery($merge, '//*[@data-test="confirm-merge-first-5"][contains(@class,"text-red-400!")]')->length)->toBe(0)
        ->and(htmlQuery($merge, '//*[@data-test="confirm-merge-first-5"]/svg')->length)->toBe(0);
});

test('a confirm dialog with a trigger slot opens itself by name', function () {
    $html = renderedComponent('<x-confirm-dialog name="remove-media" title="Remove?" confirm="Remove record" action="remove"><x-slot:trigger><x-cta variant="danger" icon="trash">Remove</x-cta></x-slot:trigger></x-confirm-dialog>');

    expect(htmlQuery($html, '//div[@data-flux-modal-trigger][contains(@*[name()="x-on:click"], "remove-media")]//button[normalize-space()="Remove"]')->length)->toBe(1);
});

test('the table footer names one row in the singular', function () {
    $page = new LengthAwarePaginator([1], 1, 10, 1);

    expect(renderedComponent('<x-admin-table label="Pairs" :paginator="$p" noun="pair|pairs">x</x-admin-table>', ['p' => $page]))
        ->toContain('Showing 1–1 of 1 pair')->not->toContain('1 pairs');
});
