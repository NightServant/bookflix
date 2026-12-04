<?php

/*
 * <x-breadcrumbs> (Task 6.4): a nav whose last crumb is the current page, whose middle crumbs fold into one ellipsis on a phone, and whose
 * BreadcrumbList data follows the same trail (plus a `leaf`).
 */

/** @return array<string, mixed> the trail's BreadcrumbList */
function breadcrumbSchema(string $html): array
{
    preg_match('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $html, $match);

    return json_decode($match[1] ?? 'null', true, flags: JSON_THROW_ON_ERROR) ?? [];
}

test('the trail renders a nav with the last crumb as the current page and the middle ones collapsible', function () {
    $html = renderedComponent('<x-breadcrumbs :items="$items" />', ['items' => [['Home', '/home'], ['A', '/a'], ['B', '/b'], ['Now', null]]]);

    expect(htmlQuery($html, '//nav[@aria-label="Breadcrumb"]//li//a')->length)->toBe(3)
        ->and(htmlQuery($html, '//nav//*[@aria-current="page"][normalize-space()="Now"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//nav//li[contains(@class,"sm:flex")][.//a]')->length)->toBe(2)
        ->and(htmlQuery($html, '//nav//li[contains(@class,"sm:hidden")][normalize-space()="…"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//nav//li[1]/a[@href="/home"]')->length)->toBe(1);
});

test('empty items render nothing and a two-item trail has no ellipsis', function () {
    expect(trim(renderedComponent('<x-breadcrumbs :items="[]" />')))->toBe('')
        ->and(htmlQuery(renderedComponent('<x-breadcrumbs :items="$i" />', ['i' => [['Home', '/h'], ['Now', null]]]), '//li[contains(@class,"sm:hidden")]')->length)->toBe(0);
});

test('the structured data lists the trail with absolute links, the current crumb and the leaf without one', function () {
    $schema = breadcrumbSchema(renderedComponent('<x-breadcrumbs :items="$items" leaf="Dune" />', ['items' => [['Explore', '/explore'], ['813 Fiction', null]]]));

    expect($schema['@type'])->toBe('BreadcrumbList')
        ->and($schema['@context'])->toBe('https://schema.org')
        ->and($schema['itemListElement'])->toBe([
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Explore', 'item' => url('/explore')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => '813 Fiction'],
            ['@type' => 'ListItem', 'position' => 3, 'name' => 'Dune'],
        ]);
});

test('a label with a closing script tag cannot leave the structured data', function () {
    $html = renderedComponent('<x-breadcrumbs :items="$items" />', ['items' => [['Home', '/'], ['</script><script>alert(1)</script>', null]]]);

    expect($html)->not->toContain('</script><script>alert(1)')
        ->and(breadcrumbSchema($html)['itemListElement'][1]['name'])->toBe('</script><script>alert(1)</script>');
});
