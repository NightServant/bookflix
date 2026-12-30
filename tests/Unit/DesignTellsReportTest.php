<?php

/*
 * The design-tells report (Masterplan 2, Task 10.8, Part H of the brief) says something checkable about every tell, and stays true of the code it
 * points at: a file it names exists, and a number it names has its source.
 */

function designTellsReport(): string
{
    return (string) file_get_contents(dirname(__DIR__, 2).'/docs/superpowers/plans/mp2-design-tells-report.md');
}

/** The part of the report under the `##` heading that holds `$key`. */
function designTell(string $key): string
{
    preg_match('/^## [^\n]*'.preg_quote($key, '/').'[^\n]*\n(.*?)(?=^## |\z)/msi', designTellsReport(), $match);

    return $match[1] ?? '';
}

test('each of the brief\'s tells has a finding, its evidence and a fix', function (string $key) {
    expect(designTell($key))->toMatch('/^(File|Screenshot): \S/m')
        ->toMatch('/^Fix: \S/m');
})->with(['Glassmorphism', 'Font', 'Hero', 'Live demo', 'Logo', 'Numbers', 'Em-dash']);

test('the font section says what is loaded, what is named, and a free pairing', function () {
    expect(designTell('Font'))->toContain('Instrument Sans')->toContain('Netflix Sans')->toContain('OFL')
        ->toMatch('/(Newsreader|Fraunces|Inter)/');
});

test('the demo gap has its own section, and every landing number its source', function () {
    expect(designTell('Live demo gap'))->not->toBe('')
        ->and(designTell('Landing numbers'))->toContain('| Number | Where | Source |')
        ->toContain('LandingShowcase::topTen()')
        ->toContain('POOL');
});

test('the report is finished, plain, and points only at files that exist', function () {
    $report = designTellsReport();
    preg_match_all('#`((?:app|config|resources|docs|tests|public)/[^`:]*?\.[a-z]+)(?::[\d, -]+)?`#u', $report, $files);

    expect($report)->not->toContain('TBD')
        ->and(substr_count($report, '—'))->toBeLessThan(6)
        ->and(array_unique($files[1]))->not->toBeEmpty()
        ->and(array_filter(array_unique($files[1]), fn (string $file): bool => ! is_file(dirname(__DIR__, 2)."/{$file}")))->toBe([]);
});
