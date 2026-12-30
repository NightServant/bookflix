<?php

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;

/*
|--------------------------------------------------------------------------
| Every Livewire action shows that it is running (Masterplan 2, G)
|--------------------------------------------------------------------------
|
| Livewire marks the element an action started from with `data-loading` until the answer is in. The "Busy" rule in app.css dims that element and
| turns its label into a spinner, and resources/js/busy.js ignores more clicks on it; Flux's buttons bring their own spinner. Both reach buttons,
| links and column headings only, so this scan holds every `wire:click` to those, every `wire:submit` form to a submit button of ours, and every
| button that calls `$wire` from Alpine (which Livewire cannot trace back to the button) to naming its action in `wire:target`.
|
*/

/** What a trigger may be written as, and the element it renders as. */
const WIRE_TRIGGERS = [
    'button' => 'button',
    'a' => 'a',
    'x-cta' => 'button',
    'x-chip' => 'a',
    'flux:button' => 'button',
    'flux:link' => 'a',
    'flux:menu.item' => 'button',
    'flux:menu.checkbox' => 'ui-menu-checkbox',
    'flux:table.column' => 'th',
];

/** @var array<string, string> 'path: trigger' => why it is not in the list above. */
const WIRE_LOADING_EXCEPTIONS = [
    'components/stepper.blade.php: {{ $tag }}' => 'A button whenever it carries wire:click, a div otherwise.',
];

/**
 * Every opening tag in the views, comments left out.
 *
 * @return Collection<int, array{path: string, line: int, name: string, tag: string, source: string, offset: int}>
 */
function viewTags(): Collection
{
    static $tags;

    return $tags ??= collect(File::allFiles(resource_path('views')))
        ->reject(fn (SplFileInfo $file): bool => str_contains($file->getPathname(), '/views/flux/') || str_contains($file->getPathname(), '/views/vendor/'))
        ->flatMap(function (SplFileInfo $file): array {
            $source = preg_replace_callback('/\{\{--.*?--\}\}/s', fn (array $match): string => preg_replace('/[^\n]/', ' ', $match[0]), $file->getContents());
            preg_match_all('/<([a-zA-Z][\w:.\-]*|\{\{ \$tag \}\})((?:\{\{.*?\}\}|"[^"]*"|\'[^\']*\'|->|=>|[^<>"\'])*+)>/s', $source, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

            return array_map(fn (array $match): array => [
                'path' => str_replace(resource_path('views').'/', '', $file->getPathname()),
                'line' => substr_count($source, "\n", 0, $match[0][1]) + 1,
                'name' => $match[1][0],
                'tag' => $match[0][0],
                'source' => $source,
                'offset' => $match[0][1],
            ], $matches);
        });
}

/**
 * The elements a rule or a script names, from the list its pattern captures.
 *
 * @return list<string>
 */
function busyElements(string $path, string $pattern): array
{
    preg_match($pattern, (string) @file_get_contents(resource_path($path)), $match);

    return array_map(trim(...), explode(',', $match[1] ?? ''));
}

/**
 * @param  Collection<int, array<string, mixed>>  $tags
 * @return list<string>
 */
function offendingTags(Collection $tags): array
{
    return $tags->map(fn (array $tag): string => "{$tag['path']}:{$tag['line']} <{$tag['name']}>")->values()->all();
}

test('the scan reads every trigger in the views', function () {
    $written = collect(File::allFiles(resource_path('views')))
        ->sum(fn (SplFileInfo $file): int => preg_match_all('/\swire:(?:click|submit)[\w.]*="/', preg_replace('/\{\{--.*?--\}\}/s', '', $file->getContents())));

    $read = viewTags()->sum(fn (array $tag): int => preg_match_all('/\swire:(?:click|submit)[\w.]*="/', $tag['tag']));

    expect($read)->toBe($written)->toBeGreaterThan(150);
});

test('every wire:click is on something that can show it is running', function () {
    $offenders = viewTags()
        ->filter(fn (array $tag): bool => (bool) preg_match('/\swire:click[\w.]*="([^"]*)"/', $tag['tag']))
        ->reject(fn (array $tag): bool => array_key_exists($tag['name'], WIRE_TRIGGERS))
        ->reject(fn (array $tag): bool => array_key_exists("{$tag['path']}: {$tag['name']}", WIRE_LOADING_EXCEPTIONS));

    expect(offendingTags($offenders))->toBe([]);
});

test('every wire:submit form has a submit button of ours, which Livewire disables and Flux spins', function () {
    $offenders = viewTags()
        ->filter(fn (array $tag): bool => (bool) preg_match('/\swire:submit[\w.]*="/', $tag['tag']))
        ->reject(function (array $tag): bool {
            $form = substr($tag['source'], $tag['offset'], strpos($tag['source'], '</form>', $tag['offset']) - $tag['offset']);

            return (bool) preg_match('/<(?:x-cta|flux:button)\b(?:"[^"]*"|\'[^\']*\'|->|=>|[^<>"\'])*\stype="submit"/s', $form);
        });

    expect(offendingTags($offenders))->toBe([]);
});

test('every button that calls the server from Alpine names the action it waits for', function () {
    $offenders = viewTags()
        ->filter(fn (array $tag): bool => in_array($tag['name'], ['button', 'x-cta', 'flux:button'], true))
        ->filter(fn (array $tag): bool => (bool) preg_match('/(?:x-on:|@)click[\w.]*="[^"]*\$wire\.\w+\(/', $tag['tag']))
        ->reject(fn (array $tag): bool => str_contains($tag['tag'], 'wire:target="') && preg_match('/:loading="true"|wire:loading/', $tag['tag']));

    expect(offendingTags($offenders))->toBe([]);
});

test('the exceptions still name a trigger each, with a reason', function () {
    $keys = viewTags()->map(fn (array $tag): string => "{$tag['path']}: {$tag['name']}");

    foreach (WIRE_LOADING_EXCEPTIONS as $key => $reason) {
        expect($keys)->toContain($key)->and($reason)->not->toBeEmpty();
    }

    expect(count(WIRE_LOADING_EXCEPTIONS))->toBeLessThan(5);
});

test('each kind of trigger renders as an element the busy rule and the click guard reach', function (string $name, string $element) {
    $html = trim(Blade::render("<{$name} wire:click=\"go\" aria-label=\"Go\">Go</{$name}>"));

    // Flux wraps some of its output; the trigger is the element that carries the directive.
    expect($html)->toMatch('/<'.$element.'\b[^>]*wire:click="go"/')
        ->and(busyElements('css/app.css', '/:is\(([^)]+)\)\[data-loading\]/'))->toContain($element)
        ->and(busyElements('js/busy.js', '/const CONTROLS = \'([^\']+)\'/'))->toContain($element);
})->with(collect(WIRE_TRIGGERS)->map(fn (string $element, string $name): array => [$name, $element])->all());
