<?php

use Symfony\Component\Finder\Finder;

/*
 * The final report of Masterplan 2 (Task 10.9, Part I of the brief) keeps the brief's shape: one table with every item of the brief in it, then the
 * owner's open questions, every TODO left in the code, and what is worth knowing beyond the scope.
 */

const REPORT_ROOT = __DIR__.'/../../';

/** What the first cell of a row starts with, for every item of the brief (the masterplan's Part H matrix). */
const BRIEF_ITEMS = [
    'A1', 'A2', 'A3', 'A4', 'A5', 'A6',
    'B Broken links', 'B Buttons', 'B Horizontal scroll', 'B Mobile menu', 'B Logo', 'B Phone and email', 'B Real phone check', 'B Placeholder',
    'C1', 'C2', 'C3', 'C4',
    'D Secrets', 'D Admin routes', 'D Database', 'D Storage', 'D Input', 'D Open endpoints',
    'E',
    'F1', 'F2', 'F3', 'F4', 'F5', 'F6', 'F7', 'F8', 'F9', 'F10',
    'G', 'H', 'I',
];

function finalReport(): string
{
    return (string) file_get_contents(REPORT_ROOT.'docs/superpowers/plans/mp2-final-report.md');
}

/** @return list<list<string>> the cells of every row of the report's main table */
function finalReportRows(): array
{
    preg_match('/^\| Item \| Status \| What changed \(files\) \| Notes \|\n\|[-|]+\|\n((?:\|.*\n)+)/m', finalReport(), $table);

    return array_map(
        fn (string $line): array => array_map(trim(...), explode('|', trim($line, '|'))),
        explode("\n", trim($table[1] ?? '')),
    );
}

test('the table has the brief\'s columns and its four statuses, and no other', function () {
    $rows = finalReportRows();

    expect(count($rows))->toBeGreaterThan(count(BRIEF_ITEMS))
        ->and(array_filter($rows, fn (array $row): bool => count($row) !== 4))->toBe([])
        ->and(array_values(array_diff(array_unique(array_column($rows, 1)), ['Fixed', 'Already OK', 'Not applicable', 'Needs decision'])))->toBe([]);
});

test('every item of the brief has a row, in the brief\'s order', function () {
    $items = array_column(finalReportRows(), 0);
    $first = array_map(fn (string $id): int|false => array_find_key($items, fn (string $item): bool => preg_match('/^'.preg_quote($id, '/').'\b/', $item) === 1) ?? false, BRIEF_ITEMS);
    $sorted = $first;
    sort($sorted);

    expect(array_values(array_filter(BRIEF_ITEMS, fn (string $id, int $at): bool => $first[$at] === false, ARRAY_FILTER_USE_BOTH)))->toBe([])
        ->and($first)->toBe($sorted);
});

test('the owner\'s questions, the TODOs and the rest of the brief\'s list follow the table', function () {
    expect(finalReport())->toMatch('/^## Open questions for the owner$/m')
        ->toMatch('/^## TODO\(owner\) left in code$/m')
        ->toMatch('/^## Out of scope worth knowing$/m');
});

test('every file that still holds a TODO for the owner is in the list, as often as it says', function () {
    preg_match('/^## TODO\(owner\) left in code\n(.*?)(?=^## )/ms', finalReport(), $section);
    $left = [];

    foreach (Finder::create()->files()->in(array_map(fn (string $folder): string => REPORT_ROOT.$folder, ['app', 'config', 'database', 'resources', 'routes', 'lang'])) as $file) {
        if ($times = substr_count($file->getContents(), 'TODO(owner)')) {
            $left[str_replace((string) realpath(REPORT_ROOT).'/', '', (string) $file->getRealPath())] = $times;
        }
    }

    $listed = array_map(fn (string $path): int => substr_count($section[1] ?? '', "- `{$path}:"), array_combine(array_keys($left), array_keys($left)));

    expect($left)->not->toBeEmpty()->and($listed)->toBe($left)
        ->and($section[1] ?? '')->toContain(array_sum($left).' in the code');
});

test('the report is finished, plain, true to the tree, and holds no secret', function () {
    preg_match_all('#`((?:app|config|database|resources|routes|docs|tests|public|lang)/[^`:*{]*?\.[a-z]+)(?::\d+)?`#u', finalReport(), $files);

    expect(finalReport())->not->toContain('TBD')
        ->not->toMatch('/(sk-|ghp_|AKIA)[A-Za-z0-9]{10,}/')
        ->and(substr_count(finalReport(), '—'))->toBeLessThan(10)
        ->and($files[1])->not->toBeEmpty()
        ->and(array_values(array_filter(array_unique($files[1]), fn (string $file): bool => ! is_file(REPORT_ROOT.$file))))->toBe([]);
});
