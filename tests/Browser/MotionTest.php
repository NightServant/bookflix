<?php

use App\Models\Genre;
use App\Models\LibraryEntry;
use App\Models\Media;
use App\Models\User;
use Database\Seeders\DeweySeeder;

/*
 * Motion in a real browser (Masterplan 2, Phase 10): what moves is short and on the tokens, and under prefers-reduced-motion nothing moves at all.
 * The tokens and the source rules are in tests/Unit/MotionTokensTest.php.
 */

beforeEach(function () {
    (new DeweySeeder)->run();

    $genre = Genre::factory()->create(['name' => 'Action', 'slug' => 'action']);
    $this->stories = Media::factory()->manga()->count(9)->sequence(fn ($sequence) => [
        'title' => 'Panel Tale '.($sequence->index + 1),
        'cover_url' => '/favicon.svg',
        'ratings_count' => 100 - $sequence->index,
        'popularity_score' => 1 - $sequence->index / 100,
        'published_on' => now()->subDays($sequence->index + 1),
    ])->create();
    $this->stories->each(fn (Media $story) => $story->genres()->attach($genre));
    classified($this->stories, '813');

    $this->reader = User::factory()->create();
    $this->desktop = ['viewport' => ['width' => 1440, 'height' => 900]];
    $this->phone = ['viewport' => ['width' => 375, 'height' => 812]];
    $this->still = $this->desktop + ['reducedMotion' => 'reduce'];
    // How many elements (their ::before and ::after included) have a transition longer than `n` seconds.
    $this->longer = fn (float $seconds): string => "Array.from(document.querySelectorAll('*')).flatMap((el) => [null, '::before', '::after'].flatMap((part) => getComputedStyle(el, part).transitionDuration.split(',').map(parseFloat))).filter((s) => s > {$seconds}).length";
});

/** Opens Home as the reader, or the landing page as a guest. */
function motionPage(string $name, array $options)
{
    if ($name !== 'landing') {
        test()->actingAs(test()->reader);
    }

    return visit(route($name, absolute: false), $options)->wait(1);
}

test('nothing a page animates runs longer than 350ms', function (string $name) {
    motionPage($name, $this->desktop)
        ->assertScript(($this->longer)(0.35), 0)
        ->assertNoJavaScriptErrors();
})->with(['landing', 'home']);

test('under reduced motion every transition is instant and no animation runs', function (string $name) {
    motionPage($name, $this->still)
        ->assertScript(($this->longer)(0), 0)
        ->assertScript('document.getAnimations().filter((animation) => animation.playState === "running").length', 0)
        ->assertNoJavaScriptErrors();
})->with(['landing', 'home']);

/** Names the first cover tile of the page `#tile` and brings it to the middle of the window. */
function firstTile($page)
{
    $page->script('(() => { const tile = document.querySelector("a.group[href*=\'/stories/\']:has([data-cover-frame])"); tile.id = "tile"; tile.scrollIntoView({ block: "center" }); })()');

    return $page->wait(0.4);
}

test('a cover grows to 1.04 for the mouse and for the keyboard, with a border step and a ring', function () {
    $scale = 'new DOMMatrix(getComputedStyle(document.querySelector("#tile img")).transform).a.toFixed(3)';
    $border = 'getComputedStyle(document.querySelector("#tile [data-cover-frame]"), "::after").borderTopColor';

    firstTile(motionPage('home', $this->desktop))
        ->assertScript($scale, '1.000')
        ->assertScript($border, 'rgba(0, 0, 0, 0)')
        ->hover('#tile')->wait(0.4)
        ->assertScript($scale, '1.040')
        ->assertScript($border, 'rgb(179, 179, 179)');

    // A key press first, so the browser counts the focus as the keyboard's.
    $page = firstTile(motionPage('home', $this->desktop)->keys(':root', 'Tab'));
    $page->script('document.querySelector("#tile").focus()');
    $page->wait(0.4)
        ->assertScript($scale, '1.040')
        ->assertScript($border, 'rgb(179, 179, 179)')
        ->assertScript('getComputedStyle(document.activeElement).boxShadow.includes("64, 97, 231")', true);
});

test('only transform, opacity and colour change on the parts that answer a pointer', function () {
    $parts = 'Array.from(document.querySelectorAll(".press, .lift, [data-cover-frame]"))';
    // Tailwind's transition-colors names every colour property there is, the fill, the stroke and the gradient stops among them.
    $moving = "{$parts}.flatMap((el) => [null, '::after'].flatMap((part) => getComputedStyle(el, part).transitionProperty.split(', '))).filter((name) => ! /^(all|none|transform|opacity|fill|stroke|.*color|--tw-gradient-.*)$/.test(name))";

    motionPage('home', $this->desktop)
        ->assertScript("{$parts}.length > 3", true)
        ->assertScript("{$moving}.join()", '')
        ->assertScript('Array.from(document.querySelectorAll(".press, .lift")).every((el) => getComputedStyle(el).transitionProperty !== "all")', true)
        ->assertScript('document.querySelectorAll("[data-flux-button].press").length > 0', true);
});

test('a touch screen shows the tile menu without a hover', function () {
    [$this->reader] = richReader();

    // A tablet: wide enough that only the coarse pointer, not the width, can be the reason.
    motionPage('home', ['viewport' => ['width' => 1024, 'height' => 1366], 'hasTouch' => true, 'isMobile' => true])
        ->assertScript('Array.from(document.querySelectorAll("[data-tile-menu]")).length > 0', true)
        ->assertScript('Array.from(document.querySelectorAll("[data-tile-menu]")).every((el) => getComputedStyle(el).opacity === "1")', true);
});

test('under reduced motion a cover stays the size it is', function () {
    firstTile(motionPage('home', $this->still))
        ->hover('#tile')->wait(0.3)
        ->assertScript('getComputedStyle(document.querySelector("#tile img")).transform', 'none');
});

/** Notes the name of every CSS animation that starts on the page from now on. */
const ANIMATION_LOG = 'window.started = []; document.addEventListener("animationstart", (event) => window.started.push(event.animationName), true)';

test('a switch slides and changes colour, and "Saved." comes with a check that moves nothing', function () {
    $this->actingAs($this->reader);
    $setting = '[data-test=personalization-setting]';
    $knob = "getComputedStyle(document.querySelector('{$setting} ui-switch > span')).translate";
    $track = "getComputedStyle(document.querySelector('{$setting} ui-switch')).backgroundColor";
    $height = "document.querySelector('{$setting}').getBoundingClientRect().height";

    $page = visit(route('settings.edit', absolute: false), $this->desktop)->wait(1);
    $page->script("document.querySelector('{$setting}').scrollIntoView({ block: 'center' })");
    $page->script(ANIMATION_LOG);
    [$knobOn, $trackOn, $before] = [$page->script($knob), $page->script($track), $page->script($height)];

    $page->click("{$setting} ui-switch")
        ->assertScript(browserUntil("document.querySelector('{$setting} [role=status]').innerText.trim() === 'Saved.'"), true)
        ->wait(0.3)
        ->assertScript($height, $before)
        ->assertScript('window.started.includes("pop")', true);

    expect($trackOn)->toBe('rgb(255, 255, 255)')
        ->and($page->script($track))->toBe('rgb(45, 45, 45)')
        ->and($page->script($knob))->not->toBe($knobOn);
});

test('leaving a field checks it: a green check for a good value, the error for a bad one', function () {
    $this->actingAs($this->reader);
    $name = 'document.querySelector("input[autocomplete=name]")';

    $page = visit(route('settings.edit', absolute: false), $this->desktop)->wait(1)
        ->assertScript('document.querySelectorAll("[data-field-valid]").length', 0);
    $width = $page->script("{$name}.getBoundingClientRect().width");

    $page->fill('input[autocomplete=name]', 'Ada Lovelace')->keys('input[autocomplete=name]', 'Tab')
        ->assertScript(browserUntil('document.querySelector("[data-field-valid=name]") !== null'), true)
        ->assertScript('getComputedStyle(document.querySelector("[data-field-valid=name]")).color', 'rgb(70, 211, 105)')
        ->assertScript("{$name}.getBoundingClientRect().width", $width)
        ->assertNoAccessibilityIssues()
        ->fill('input[autocomplete=name]', '')->keys('input[autocomplete=name]', 'Tab')
        ->assertScript(browserUntil('document.querySelector("[data-field-valid=name]") === null && '.$name.'.getAttribute("aria-invalid") === "true"'), true)
        ->assertNoJavaScriptErrors();
});

test('the heart fills and pops when a story becomes a favorite, and not under reduced motion', function (bool $still) {
    $this->actingAs($this->reader);
    $heart = 'button[aria-label="Favorite"]';

    $page = visit(route('stories.show', $this->stories[0]->slug, absolute: false), $still ? $this->still : $this->desktop)->wait(1);
    $page->script(ANIMATION_LOG);
    // Under reduced motion the animation still "starts", for a hundredth of a millisecond; what counts is that it has no length.
    $page->click($heart)
        ->assertScript(browserUntil("document.querySelector('{$heart}').getAttribute('aria-pressed') === 'true'"), true)
        ->assertScript(browserUntil('document.querySelector("svg.pop") !== null'), true)
        ->assertScript('parseFloat(getComputedStyle(document.querySelector("svg.pop")).animationDuration) > 0.001', ! $still);

    if (! $still) {
        $page->assertScript('window.started.includes("pop")', true);
    }

    // Taking it back is no occasion.
    $page->wait(0.3)->click($heart)
        ->assertScript(browserUntil("document.querySelector('{$heart}').getAttribute('aria-pressed') === 'false'"), true)
        ->assertScript('document.querySelector("svg.pop")', null)
        ->assertNoJavaScriptErrors();
})->with(['motion' => [false], 'reduced motion' => [true]]);

/** Holds back every request from now on, and counts them. */
const SLOW_REQUESTS = 'window.requests = 0; const send = window.fetch; window.fetch = (...request) => { window.requests++; return new Promise((resolve) => setTimeout(resolve, 1500)).then(() => send(...request)); }; true';

test('a plain button in flight is dimmed, takes no second click, keeps the focus and turns into a spinner without moving', function () {
    LibraryEntry::factory()->for($this->reader)->for($this->stories[0], 'media')->create();
    $this->actingAs($this->reader);
    $button = 'window.busy';

    $page = visit(route('library.index', absolute: false), $this->desktop)->wait(1);
    // A name for the keys, and not an id: the morph would take an element with another id for another element.
    $page->script('(window.busy = [...document.querySelectorAll("button")].find((button) => button.getAttribute("wire:click") === "$toggle(\'favorites\')")).dataset.busy = "yes"');
    $page->script(SLOW_REQUESTS);
    $size = $page->script("JSON.stringify({$button}.getBoundingClientRect())");

    $page->keys('[data-busy]', 'Enter')->wait(0.1)
        ->assertScript("{$button}.hasAttribute('data-loading')", true)
        ->assertScript("getComputedStyle({$button}).pointerEvents", 'none')
        // A quick answer never shows the spinner: it waits as long as a skeleton does.
        ->assertScript("getComputedStyle({$button}, '::before').opacity", '0')
        ->keys('[data-busy]', 'Enter')->keys('[data-busy]', 'Enter')->wait(0.5)
        ->assertScript('window.requests', 1)
        ->assertScript("getComputedStyle({$button}, '::before').opacity", '1')
        ->assertScript("getComputedStyle({$button}).opacity", '0.6')
        ->assertScript("JSON.stringify({$button}.getBoundingClientRect())", $size)
        ->assertScript(browserUntil("! {$button}.hasAttribute('data-loading')"), true)
        ->assertScript('document.activeElement === window.busy', true)
        ->assertScript("{$button}.getAttribute('aria-pressed')", 'true')
        ->wait(0.3)->assertScript("getComputedStyle({$button}).opacity", '1')
        ->assertNoJavaScriptErrors();
});

test('a call to action in flight takes no second press from the keyboard', function () {
    $this->actingAs($this->reader);
    $heart = 'button[aria-label="Favorite"]';

    $page = visit(route('stories.show', $this->stories[0]->slug, absolute: false), $this->desktop)->wait(1);
    $page->script(SLOW_REQUESTS);
    $page->keys($heart, 'Enter')->wait(0.2)->keys($heart, 'Enter')->wait(0.2)
        ->assertScript('window.requests', 1)
        ->assertScript("getComputedStyle(document.querySelector('{$heart}')).pointerEvents", 'none')
        ->assertScript(browserUntil("document.querySelector('{$heart}').getAttribute('aria-pressed') === 'true'"), true)
        ->assertScript("document.activeElement.matches('{$heart}')", true);
});

test('a skeleton waits 300ms, shows without moving the page, and a quick answer never shows it', function (string $kind) {
    $options = $kind === 'reduced motion' ? $this->still : $this->desktop;
    $this->actingAs($this->reader);
    $this->stories->each(fn (Media $story) => LibraryEntry::factory()->for($this->reader)->for($story, 'media')->create());
    $block = 'document.querySelector("[data-skeleton=grid] .skeleton")';
    $opacity = "Number(getComputedStyle({$block}).opacity)";
    // The highest opacity the skeleton reaches while the request is out.
    $watch = "window.highest = 0; (function look() { if ({$block}?.checkVisibility()) { window.highest = Math.max(window.highest, {$opacity}); } requestAnimationFrame(look); })(); true";
    $choose = 'const type = document.querySelector("#library-sort"); type.value = [...type.options].at(-1).value; type.dispatchEvent(new Event("change", { bubbles: true })); true';

    $page = visit(route('library.index', absolute: false), $options)->wait(1);
    $page->script($watch);
    $page->script($choose);
    $page->wait(1.5)->assertScript('window.highest', 0);

    $page->script(SLOW_REQUESTS);
    $height = $page->script('document.documentElement.scrollHeight');
    $page->script(str_replace('.at(-1)', '[0]', $choose));
    $page->wait(0.1)->assertScript("{$block}.checkVisibility()", true)->assertScript($opacity, 0)
        ->wait(0.8)->assertScript("{$opacity} >= 0.6", true)
        ->assertScript('Number(getComputedStyle(document.querySelector(".is-refreshing")).opacity)', 0)
        ->assertScript('document.documentElement.scrollHeight', $height);

    if ($kind === 'reduced motion') {
        $page->assertScript($opacity, 1)->wait(0.4)->assertScript($opacity, 1);
    }

    $page->assertScript(browserUntil("! {$block}.checkVisibility()"), true)
        ->assertScript('document.querySelectorAll(".is-refreshing").length', 0)
        ->assertNoJavaScriptErrors();
})->with(['motion', 'reduced motion']);

test('marking notices as read leaves the Library\'s list alone', function () {
    $this->actingAs($this->reader);
    LibraryEntry::factory()->for($this->reader)->for($this->stories[0], 'media')->create();

    $page = visit(route('library.index', absolute: false), $this->desktop)->wait(1);
    $page->script(SLOW_REQUESTS);
    $wire = 'Livewire.find(document.querySelector("#library-sort").closest("[wire\\\\:id]").getAttribute("wire:id"))';
    // Read once, while the request is out: assertScript would try again until the request had ended.
    $refreshing = fn (): mixed => $page->script('[window.requests, document.querySelectorAll(".is-refreshing").length].join()');

    $page->script("{$wire}.markEpisodeNoticesRead(); true");
    $page->wait(0.6);
    expect($refreshing())->toBe('1,0');

    $page->wait(1.5)->script("{$wire}.\$toggle('favorites'); true");
    $page->wait(0.6);
    expect($refreshing())->toBe('2,1');
    $page->assertNoJavaScriptErrors();
});

test('a skeleton lies exactly over the list it stands for', function (string $path, string $view) {
    $this->actingAs($this->reader);
    foreach (Media::query()->get() as $story) {
        LibraryEntry::factory()->for($this->reader)->for($story, 'media')->create();
    }

    $page = visit($path, $this->desktop)->wait(1);
    $page->script('document.querySelector("[data-skeleton='.$view.']").closest(".absolute").style.display = "block"');
    $tops = fn (string $list): array => $page->script('Array.from(document.querySelectorAll("'.$list.' > *")).map((el) => Math.round(el.getBoundingClientRect().top))');
    $real = $tops("[data-view={$view}]");
    $grey = array_slice($tops("[data-skeleton={$view}]"), 0, count($real));

    expect($grey[0])->toBe($real[0])
        // Covers have one height, so their rows keep step. A row of the list is as tall as its description.
        ->and($view === 'grid' ? abs(end($grey) - end($real)) : 0)->toBeLessThanOrEqual(2);
})->with([
    'the Library, covers' => ['/library', 'grid'],
    'the Library, list' => ['/library?view=list', 'list'],
    'Search, covers' => ['/search?q=Panel', 'grid'],
    'Search, list' => ['/search?q=Panel&view=list', 'list'],
]);

test('the bar on top of a page change is ink', function () {
    motionPage('home', $this->desktop)
        ->assertScript('getComputedStyle(document.documentElement).getPropertyValue("--livewire-progress-bar-color").trim()', '#fff');
});

test('the landing hero drifts a little as it scrolls away, and stays put under reduced motion', function (bool $still) {
    $stage = 'getComputedStyle(document.querySelector(".landing-stage")).transform';
    $drift = "(() => { const matrix = new DOMMatrix({$stage}); return matrix.m42; })()";

    $page = motionPage('landing', $still ? $this->still : $this->desktop);
    $page->assertScript("Math.abs({$drift}) < 0.5", true);
    $page->script('window.scrollTo(0, 300)');
    $page->wait(0.3);

    if ($still) {
        $page->assertScript($stage, 'none');

        return;
    }

    $page->assertScript("{$drift} < -1 && {$drift} >= -24", true);
    $page->script('window.scrollTo(0, document.documentElement.scrollHeight)');
    $page->wait(0.3)->assertScript("{$drift} >= -24.1", true)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors();
})->with(['motion' => [false], 'reduced motion' => [true]]);

test('a shelf reveals once: scrolling back to it plays nothing', function () {
    $page = motionPage('home', ['viewport' => ['width' => 1440, 'height' => 500]]);
    $track = 'document.querySelector("[x-motion-reveal]")';

    $page->script("{$track}.scrollIntoView({ block: 'center' })");
    $page->wait(1.2)->assertScript("[...{$track}.children].every((tile) => tile.style.opacity === '' && tile.style.transform === '' && getComputedStyle(tile).opacity === '1')", true);
    $page->script('window.faded = 0; new MutationObserver(() => window.faded++).observe('.$track.', { subtree: true, attributes: true, attributeFilter: ["style"] }); window.scrollTo(0, document.documentElement.scrollHeight)');
    $page->wait(0.3)->script("{$track}.scrollIntoView({ block: 'center' })");
    $page->wait(0.6)->assertScript('window.faded', 0);
});

test('nothing shifts while a page loads and scrolls', function (string $name, string $screen) {
    $page = motionPage($name, $this->{$screen});
    // Buffered, so the shifts from before this line count too.
    $page->script('window.shift = 0; new PerformanceObserver((list) => list.getEntries().forEach((entry) => { entry.hadRecentInput || (window.shift += entry.value); })).observe({ type: "layout-shift", buffered: true }); true');
    scrolledThrough($page);
    $page->wait(0.5);

    expect($page->script('window.shift'))->toBeLessThan(0.02);
    $page->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
})->with(['landing', 'home'])->with(['desktop', 'phone']);

test('an answer in the FAQ fades in where it stands', function () {
    $panel = 'document.querySelector("#faq-answer-2")';

    $page = motionPage('landing', $this->desktop);
    $page->script('document.querySelector("#faq").scrollIntoView()');
    $page->click('#faq-question-2')->wait(0.05);
    $height = $page->script("{$panel}.getBoundingClientRect().height");

    $page->wait(0.4)->assertScript("{$panel}.getBoundingClientRect().height", $height)
        ->assertScript("getComputedStyle({$panel}).visibility", 'visible')
        ->assertScript("getComputedStyle({$panel}.firstElementChild).opacity", '1')
        ->assertScript("document.querySelector('#faq-answer-0').getBoundingClientRect().height", 0);

    expect($height)->toBeGreaterThan(40);
});

/** Whether the page can be scrolled: neither the document nor the body is locked. */
const UNLOCKED = '[document.documentElement, document.body].every((el) => getComputedStyle(el).overflowY !== "hidden")';

test('the search palette fades and scales in, holds the focus, and gives it and the page back', function (bool $still) {
    $page = motionPage('home', $still ? $this->still : $this->desktop);
    $panel = 'document.querySelector("[data-palette-panel]")';

    $page->script('document.querySelector("button[aria-haspopup=dialog][aria-keyshortcuts]").focus()');
    $page->script(<<<'JS'
        window.seen = []; (function look() {
            const [panel, overlay] = [document.querySelector("[data-palette-panel]"), document.querySelector("[x-dialog\\:overlay]")];
            [panel, overlay].forEach((el, i) => el.checkVisibility() && window.seen.push([i, getComputedStyle(el).transitionDuration, getComputedStyle(el).opacity]));
            requestAnimationFrame(look);
        })(); true
        JS);
    $page->keys(':root', 'Control+k')
        ->assertScript(browserUntil("getComputedStyle({$panel}).opacity === '1' && {$panel}.contains(document.activeElement)"), true)
        ->wait(0.4)
        ->assertScript('window.seen.some(([i, duration, opacity]) => i === 0 && duration.startsWith("0.3s") && Number(opacity) < 1)', ! $still)
        ->assertScript('window.seen.some(([i, duration, opacity]) => i === 1 && duration.startsWith("0.25s") && Number(opacity) < 1)', ! $still)
        ->assertScript(UNLOCKED, false)
        ->assertScript('document.activeElement.closest("[role=dialog]") !== null', true);

    // The first Escape can close the list of results, the next one the dialog.
    $page->keys(':focus', 'Escape')->wait(0.2)->script("{$panel}.checkVisibility() && document.activeElement.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true })); true");
    $page->assertScript(browserUntil("! {$panel}.checkVisibility()"), true)
        ->assertScript(browserUntil(UNLOCKED), true)
        ->assertScript('document.activeElement.getAttribute("aria-haspopup")', 'dialog')
        ->assertNoJavaScriptErrors();
})->with(['motion' => [false], 'reduced motion' => [true]]);

test('a drawer slides in from its edge, holds the focus, and gives it and the page back', function (bool $still) {
    $this->actingAs($this->reader);
    $sheet = 'document.querySelector("dialog[open][data-flux-flyout]")';

    $page = visit(route('search', ['q' => 'Panel'], absolute: false), $this->phone + ($still ? ['reducedMotion' => 'reduce'] : []))->wait(1);
    $page->script('[...document.querySelectorAll("button")].find((button) => /^Filters/.test(button.innerText.trim()) && button.checkVisibility()).dataset.opener = "yes"');
    $page->script('document.querySelector("[data-opener]").focus()');
    $page->script(<<<'JS'
        window.path = []; (function look() {
            const sheet = document.querySelector("dialog[open][data-flux-flyout]");
            sheet && window.path.push(new DOMMatrix(getComputedStyle(sheet).transform).m41);
            requestAnimationFrame(look);
        })(); true
        JS);

    $page->keys('[data-opener]', 'Enter')
        ->assertScript(browserUntil("{$sheet} && {$sheet}.contains(document.activeElement)"), true)
        ->assertScript("getComputedStyle({$sheet}).transitionDuration.split(',').every((time) => time.trim() === '".($still ? '0s' : '0.3s')."')", true)
        ->wait(0.5)
        ->assertScript('window.path.some((x) => x > 5)', ! $still)
        ->assertScript('window.path.at(-1)', 0)
        ->assertScript(UNLOCKED, false);

    $page->keys(':focus', 'Escape')
        ->assertScript(browserUntil('document.querySelector("dialog[open]") === null'), true)
        ->assertScript(browserUntil(UNLOCKED), true)
        ->assertScript('document.activeElement.hasAttribute("data-opener")', true)
        ->assertNoJavaScriptErrors();
})->with(['motion' => [false], 'reduced motion' => [true]]);

test('one page fades into the next where each stands, the page can be used meanwhile, and reduced motion swaps at once', function (bool $still) {
    $page = motionPage('home', $still ? $this->still : $this->desktop);
    $page->script('window.scrollTo(0, 400)');
    $top = 'Math.round(document.querySelector("[wire\\\\:transition\\\\.navigate=\'\']").getBoundingClientRect().top)';
    $from = $page->wait(0.3)->script($top);
    $page->script(<<<'JS'
        // Read just after each frame is painted, so it is what the reader saw.
        window.fades = []; (function look() {
            document.getAnimations().forEach((animation) => {
                const part = animation.effect?.pseudoElement;
                part?.startsWith("::view-transition") && window.fades.push([part, animation.effect.getTiming().duration]);
            });
            // Only while the two pages are fading: before that the old page is a frozen picture.
            if (document.getAnimations().some((animation) => animation.effect?.pseudoElement === "::view-transition-old(livewire-navigate)")) {
                (window.old ??= new Set()).add(getComputedStyle(document.documentElement, "::view-transition-old(livewire-navigate)").translate);
                window.through ??= getComputedStyle(document.documentElement, "::view-transition").pointerEvents;
                window.header ??= [getComputedStyle(document.documentElement, "::view-transition-group(site-header)").zIndex, getComputedStyle(document.documentElement, "::view-transition-new(site-header)").animationName].join(" ");
            }
            requestAnimationFrame(() => setTimeout(look));
        })(); true
        JS);
    $page->script('document.querySelector("header a[href$=\'/discover\']").click()');
    $page->wait(1.5)->assertPathIs('/discover')
        ->assertScript('window.fades.some(([part]) => part === "::view-transition-new(livewire-navigate)")', ! $still)
        ->assertScript('window.fades.every(([, duration]) => duration <= 350)', true)
        ->assertScript('document.querySelectorAll("[wire\\\\:transition\\\\.navigate=\'\']").length', 1);

    if (! $still) {
        // The page being left was scrolled, and stays there as it fades; nothing slides.
        expect($from)->toBeLessThan(-100);
        $page->assertScript('[...window.old].join("|")', '0px '.($from - $page->script($top)).'px')
            ->assertScript('window.fades.some(([part]) => part === "::view-transition-group(livewire-navigate)")', false)
            ->assertScript('window.through', 'none')
            // The header stands still above the content that fades under it.
            ->assertScript('window.header', '1 none');
    }

    $page->assertScript('window.scrollY', 0)->assertNoJavaScriptErrors();
})->with(['motion' => [false], 'reduced motion' => [true]]);
