<?php

use Symfony\Component\Finder\Finder;

/*
|--------------------------------------------------------------------------
| Motion tokens (Masterplan 2, Phase 10)
|--------------------------------------------------------------------------
|
| Every duration and easing comes from the tokens in resources/css/app.css and their twin, MOTION in resources/js/motion.js. These tests read the
| source files, so a literal duration, or a token that drifts from its twin, fails the moment it lands.
|
*/

/** Loops that run on their own and answer nothing the reader did, so the 350ms cap does not apply (P10-R2). Each is off under reduced motion. */
const AMBIENT_LOOPS = ['landing-float', 'landing-drift', 'reader-spin', 'assistant-dot', 'assistant-caret', 'skeleton-pulse'];

function projectFile(string $path): string
{
    return (string) file_get_contents(dirname(__DIR__, 2).'/'.$path);
}

/** A stylesheet without its comments. */
function stylesheet(string $path): string
{
    return (string) preg_replace('~/\*.*?\*/~s', '', projectFile($path));
}

/** The value of a duration token in milliseconds. */
function motionToken(string $name): ?int
{
    return preg_match('/--'.preg_quote($name, '/').':\s*(\d+)ms;/', stylesheet('resources/css/app.css'), $match) === 1 ? (int) $match[1] : null;
}

/**
 * @return array<string, string> [path => source], comments taken out
 */
function viewSources(): array
{
    $sources = [];

    foreach (Finder::create()->files()->in(dirname(__DIR__, 2).'/resources/views')->name('*.blade.php') as $file) {
        $sources[$file->getRelativePathname()] = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $file->getContents());
    }

    return $sources;
}

test('the motion tokens sit in their ranges', function () {
    expect(motionToken('motion-fast'))->toBeBetween(100, 150)
        ->and(motionToken('motion-base'))->toBeBetween(200, 250)
        ->and(motionToken('motion-slow'))->toBe(300)
        ->and(motionToken('motion-stagger'))->toBe(40)
        ->and(motionToken('skeleton-delay'))->toBe(300);

    expect(stylesheet('resources/css/app.css'))
        ->toContain('--press-scale: 0.98;')
        ->toContain('--lift-scale: 1.04;')
        ->toContain('--ease-out-bookflix: cubic-bezier(0.2, 0, 0, 1);')
        ->toContain('--ease-in-out-bookflix: cubic-bezier(0.4, 0, 0.2, 1);')
        // A bare `transition-*` class is on the tokens too.
        ->toContain('--default-transition-duration: var(--motion-fast);')
        ->toContain('--default-transition-timing-function: var(--ease-out-bookflix);');
});

test('MOTION in motion.js matches the CSS tokens', function () {
    preg_match('/export const MOTION = \{(.*?)\n\};/s', projectFile('resources/js/motion.js'), $object);

    foreach (['fast' => 'motion-fast', 'base' => 'motion-base', 'slow' => 'motion-slow', 'skeletonDelay' => 'skeleton-delay'] as $key => $token) {
        expect(preg_match("/\\b{$key}: (\\d+),/", $object[1] ?? '', $value))->toBe(1)
            ->and((int) $value[1])->toBe(motionToken($token), "MOTION.{$key} and --{$token} differ");
    }

    foreach (['easeOut' => 'ease-out-bookflix', 'easeInOut' => 'ease-in-out-bookflix'] as $key => $token) {
        expect(preg_match("/\\b{$key}: \\[(.+?)\\],/", $object[1] ?? '', $value))->toBe(1)
            ->and(stylesheet('resources/css/app.css'))->toContain("--{$token}: cubic-bezier({$value[1]});");
    }
});

test('no stylesheet carries a literal duration', function (string $path) {
    $css = (string) preg_replace('/@theme \{.*?\n\}/s', '', stylesheet($path));

    preg_match_all('/\b(?:transition|animation)[\w-]*:[^;{}]*;/', $css, $declarations);

    $offenders = collect($declarations[0])
        ->reject(fn (string $declaration): bool => collect(AMBIENT_LOOPS)->contains(fn (string $loop): bool => str_contains($declaration, $loop)))
        // Zero is "off", and so is the 0.01ms of the reduced-motion rule. The negative delays only start the landing's drifting covers out of step.
        ->filter(fn (string $declaration): bool => preg_match('/(?<![\w.-])(?!0m?s\b)(?!0\.01ms\b)\d+(?:\.\d+)?m?s\b/', $declaration) === 1)
        ->values();

    expect($offenders->all())->toBe([]);
})->with(['resources/css/app.css', 'resources/css/landing.css']);

test('no view carries a literal duration', function () {
    $offenders = collect(viewSources())
        ->filter(fn (string $source): bool => preg_match('/\bduration-(?!0\b)\d|\.duration\.\d|\b(?:transition|animation)[\w-]*:\s?[^;"{}]*\b\d+m?s\b/', $source) === 1)
        ->keys();

    expect($offenders->all())->toBe([]);
});

test('no script carries a literal duration', function () {
    // book-scene.js turns a WebGL book by its own clock; it never starts under reduced motion.
    $offenders = collect(glob(dirname(__DIR__, 2).'/resources/js/*.js'))
        ->reject(fn (string $file): bool => basename($file) === 'book-scene.js')
        ->filter(fn (string $file): bool => preg_match('/\bduration: \d|transition: \'[^\']*\d+m?s/', (string) file_get_contents($file)) === 1)
        ->map(fn (string $file): string => basename($file));

    expect($offenders->values()->all())->toBe([]);
});

test('one rule stops every transition and animation under reduced motion', function () {
    preg_match('/@layer base \{.*?prefers-reduced-motion: reduce\) \{\s*\*,(.*?)\}/s', stylesheet('resources/css/app.css'), $rule);

    expect($rule[1] ?? '')
        ->toContain('::before')->toContain('::after')->toContain('::backdrop')
        ->toContain('transition-duration: 0s !important')
        ->toContain('transition-delay: 0s !important')
        ->toContain('animation-duration: 0.01ms !important')
        ->toContain('animation-iteration-count: 1 !important')
        ->toContain('scroll-behavior: auto !important');
});

/** The body of an `@utility` in app.css. */
function utilityRule(string $name): string
{
    preg_match('/@utility '.preg_quote($name, '/').' \{(.*?)\n\}/s', stylesheet('resources/css/app.css'), $rule);

    return $rule[1] ?? '';
}

test('a press and a lift read their scale from the tokens and stand still under reduced motion', function () {
    expect(utilityRule('press'))
        ->toMatch('/&:active \{\s*transform: scale\(var\(--press-scale\)\);/')
        ->toMatch('/prefers-reduced-motion: reduce\) \{\s*transform: none !important;/');

    expect(utilityRule('lift'))
        ->toContain('scale(var(--lift-scale))')
        ->toContain('scale(var(--press-scale))')
        // The keyboard gets what the mouse gets; a hover that touch would leave stuck on is for real pointers only.
        ->toContain(':focus-visible')
        ->toContain('@media (hover: hover)')
        ->toMatch('/prefers-reduced-motion: reduce\) \{\s*transform: none !important;/');
});

test('what the Top 10 shows on hover also shows on a touch screen', function () {
    expect(stylesheet('resources/css/landing.css'))
        ->toMatch('/@media \(hover: none\) \{\s*\.landing-top__title \{\s*opacity: 1;/')
        ->toContain('scale(var(--lift-scale))');
});

test('a skeleton waits before it shows, and the wait is a token', function () {
    preg_match('/@utility skeleton \{(.*?)\n\}/s', stylesheet('resources/css/app.css'), $utility);

    expect($utility[1] ?? '')->toContain('opacity: 0;')
        ->toMatch('/skeleton-in var\(--motion-base\) var\(--ease-out-bookflix\) var\(--skeleton-delay\) forwards/')
        ->toMatch('/skeleton-pulse [\d.]+s ease-in-out calc\(var\(--skeleton-delay\) \+ var\(--motion-base\)\) infinite alternate/');
});

/** What moves the rest of the page when it changes. */
const LAYOUT_PROPERTIES = '(?:(?:min-|max-)?(?:width|height|inline-size|block-size)|margin[\w-]*|padding[\w-]*|top|right|bottom|left|inset[\w-]*|gap|font-size|line-height|grid-template[\w-]*|flex-basis|border(?:-\w+)?-width)';

test('nothing animates a layout property', function () {
    $offenders = [];

    foreach (['resources/css/app.css', 'resources/css/landing.css'] as $path) {
        $css = stylesheet($path);

        preg_match_all('/\btransition(?:-property)?:[^;{}]*;/', $css, $transitions);
        array_push($offenders, ...preg_grep('/(?<![\w-])(?:all|'.LAYOUT_PROPERTIES.')(?![\w-])/', $transitions[0]));

        preg_match_all('/@keyframes ([\w-]+) (\{(?:[^{}]|(?2))*\})/', $css, $keyframes, PREG_SET_ORDER);
        expect($keyframes)->not->toBeEmpty();

        foreach ($keyframes as [, $name, $body]) {
            preg_match('/(?<![\w-])'.LAYOUT_PROPERTIES.'\s*:/', $body) && $offenders[] = "@keyframes {$name}";
        }
    }

    foreach (viewSources() as $path => $source) {
        preg_match_all('/\btransition-all\b|\bx-collapse\b|\btransition-\[[^\]]*\]/', $source, $classes);
        $moving = preg_grep('/^(?:transition-all|x-collapse)$|(?<![\w-])'.LAYOUT_PROPERTIES.'(?![\w-])/', $classes[0]);
        $moving === [] || $offenders[] = $path.': '.implode(', ', $moving);
    }

    foreach (glob(dirname(__DIR__, 2).'/resources/js/{,*/}*.js', GLOB_BRACE) as $path) {
        preg_match_all('/\banimate\((?:[^;]*?)\}\s*[,)]/s', (string) file_get_contents($path), $calls);
        preg_grep('/(?<![\w-])(?:width|height|margin\w*|padding\w*|top|left|right|bottom)\s*:/', $calls[0]) && $offenders[] = basename($path);
    }

    expect($offenders)->toBe([]);
});

test('two things reveal themselves on scroll, a short way and once', function () {
    $views = array_keys(array_filter(viewSources(), fn (string $source): bool => preg_match('/<[^>]*\sx-motion-reveal\b/s', $source) === 1));
    preg_match('/function reveal\(.*?\n\}/s', projectFile('resources/js/motion.js'), $reveal);

    expect($views)->toEqualCanonicalizing(['components/shelf.blade.php', 'components/landing/scattered.blade.php'])
        ->and($reveal[0] ?? '')->toContain('translateY(8px)')
        ->toMatch('/inView\(el, \(\) => \{\s*(?:\/\/[^\n]*\s*)*stopObserving\(\);/');
});

test('dialogs open on the tokens, and the palette fades and scales like them', function () {
    $css = stylesheet('resources/css/app.css');
    $palette = viewSources()['components/command-palette.blade.php'];

    expect($css)->toMatch('/\[data-flux-modal\] > dialog\[open\],\s*dialog\[open\] \[data-flux-modal-content\] \{[^}]*transition-duration: var\(--motion-slow\);/')
        ->toMatch('/\[data-flux-modal\] > dialog\[open\]::backdrop \{[^}]*transition-duration: var\(--motion-base\);/')
        ->and($palette)->toMatch('/x-dialog:overlay[^>]*x-transition:enter="[^"]*duration-\(--motion-base\)/s')
        ->toMatch('/x-dialog:panel[^>]*x-transition:enter="[^"]*duration-\(--motion-slow\)/s')
        ->not->toContain('x-motion-expand');
});

test('every shell but the reader\'s marks its content for the cross-fade between pages', function () {
    $marked = fn (string $mark): array => array_keys(array_filter(viewSources(), fn (string $source): bool => preg_match('/wire:transition\.navigate'.$mark.'/', $source) === 1));

    expect($marked('(?!=)'))->toEqualCanonicalizing(['layouts/app.blade.php', 'layouts/admin.blade.php', 'layouts/landing.blade.php', 'layouts/auth/simple.blade.php', 'layouts/auth/split.blade.php'])
        // What stands still above the content while it fades has a layer of its own.
        ->and($marked('="site-header"'))->toEqualCanonicalizing(['layouts/app/header.blade.php', 'layouts/admin.blade.php', 'components/landing/header.blade.php'])
        ->and($marked('="bottom-bar"'))->toEqualCanonicalizing(['components/bottom-nav.blade.php', 'components/landing/sticky-cta.blade.php']);
});
