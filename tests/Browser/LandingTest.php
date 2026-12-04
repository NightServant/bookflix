<?php

use App\Models\Media;
use Illuminate\Support\Facades\Cache;

/*
 * The public landing page in a real browser: the FAQ by keyboard, the Top 10 grid and its edges, the walkthrough that pins on a wide
 * screen and stacks on a phone, motion switched off under prefers-reduced-motion, no sideways scroll, no script errors, and axe.
 * What the page contains is in tests/Feature/LandingTest.php. Covers are a local file, so no network is needed.
 */

beforeEach(function () {
    popularStories(45);

    $this->desktop = ['viewport' => ['width' => 1440, 'height' => 900]];
    $this->phone = ['viewport' => ['width' => 390, 'height' => 844]];
    $this->still = ['viewport' => ['width' => 1440, 'height' => 900], 'reducedMotion' => 'reduce'];
    $this->landing = route('landing', absolute: false);

    $this->expanded = 'Array.from(document.querySelectorAll("[data-faq-button]")).map((button) => button.getAttribute("aria-expanded")).join(",")';
    $this->focusedId = 'document.activeElement.id';
});

test('the FAQ opens and closes from the keyboard, one answer at a time', function () {
    $page = visit($this->landing, $this->desktop)->wait(1);

    $page->script('document.getElementById("faq-question-0").focus()');

    $page->assertScript($this->expanded, 'false,false,false,false,false')
        ->keys('#faq-question-0', 'Enter')->wait(0.6)
        ->assertScript($this->expanded, 'true,false,false,false,false')
        ->assertScript('getComputedStyle(document.getElementById("faq-answer-0")).visibility', 'visible')
        ->assertScript('document.getElementById("faq-answer-0").getBoundingClientRect().height > 40', true)
        ->assertScript('getComputedStyle(document.getElementById("faq-answer-1")).visibility', 'hidden');

    // Down moves to the next question without opening it; opening it closes the first.
    $page->keys('#faq-question-0', 'ArrowDown')->assertScript($this->focusedId, 'faq-question-1')
        ->assertScript($this->expanded, 'true,false,false,false,false')
        ->keys('#faq-question-1', 'Enter')->wait(0.6)
        ->assertScript($this->expanded, 'false,true,false,false,false');

    // Enter on the open one closes it, End goes to the last question and Home back to the first.
    $page->keys('#faq-question-1', 'Enter')->wait(0.6)->assertScript($this->expanded, 'false,false,false,false,false')
        ->keys('#faq-question-1', 'End')->assertScript($this->focusedId, 'faq-question-4')
        ->keys('#faq-question-4', 'Home')->assertScript($this->focusedId, 'faq-question-0')
        ->assertNoJavaScriptErrors();
});

test('the FAQ answers open with a click too, and the plus turns into a close', function () {
    $page = visit($this->landing, $this->desktop)->wait(1);

    $page->click('#faq-question-2')->wait(0.6)
        ->assertScript($this->expanded, 'false,false,true,false,false')
        ->assertScript('document.querySelector("#faq-question-2 svg").classList.contains("landing-faq__icon--open")', true)
        ->assertSee('Libraries file books by class')
        ->click('#faq-question-4')->wait(0.6)
        ->assertScript($this->expanded, 'false,false,false,false,true')
        ->assertScript('document.querySelector("#faq-question-2 svg").classList.contains("landing-faq__icon--open")', false);
});

test('the Top 10 is two still rows of five, its outer edges on the heading text', function () {
    $page = visit($this->landing, $this->desktop)->wait(1);

    $cells = 'Array.from(document.querySelectorAll(".landing-top__item")).map((el) => el.getBoundingClientRect())';
    $heading = 'document.querySelector("#top-ten-title").getBoundingClientRect()';
    $container = 'document.querySelector(".landing-top").parentElement';

    $page->assertScript("{$cells}.length", 10)
        ->assertScript("new Set({$cells}.map((box) => Math.round(box.top))).size", 2)
        ->assertScript("{$cells}.filter((box) => Math.round(box.top) === Math.round({$cells}[0].top)).length", 5)
        ->assertScript("Math.abs({$cells}[0].left - {$heading}.left) < 1", true)
        ->assertScript("(() => { const box = {$container}.getBoundingClientRect(); const pad = parseFloat(getComputedStyle({$container}).paddingRight); return Math.abs({$cells}[4].right - (box.right - pad)) < 1; })()", true)
        ->assertScript('Array.from(document.querySelectorAll(".landing-top, .landing-top__item")).every((el) => getComputedStyle(el).animationName === "none")', true)
        ->assertScript('document.querySelectorAll("#top-10 button").length', 0)
        ->assertNoJavaScriptErrors();
});

test('on a phone the Top 10 is two to a row and nothing scrolls sideways', function () {
    $page = visit($this->landing, $this->phone)->wait(1);

    $page->assertScript('new Set(Array.from(document.querySelectorAll(".landing-top__item")).map((el) => Math.round(el.getBoundingClientRect().left))).size', 2)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
});

test('the Top 10 has no layout shift: every poster has its size before a single cover has loaded', function () {
    $page = visit($this->landing, $this->desktop)->wait(1);

    $page->assertScript('Array.from(document.querySelectorAll(".landing-top__poster")).every((el) => el.getBoundingClientRect().height > 150)', true);
});

test('with reduced motion nothing on the page moves: no drifting books, no pinned walkthrough', function () {
    $page = visit($this->landing, $this->still)->wait(1);

    $page->assertScript('Array.from(document.querySelectorAll(".landing-book, .landing-book__float, .landing-heap__item")).every((el) => getComputedStyle(el).animationName === "none")', true)
        ->assertScript('document.querySelector(".landing-walk").hasAttribute("data-live")', false)
        ->assertScript('document.querySelector("[data-scene-cover]").dataset.scene', 'skipped')
        ->assertScript('Array.from(document.querySelectorAll(".landing-book")).filter((el) => { const box = el.getBoundingClientRect(); return getComputedStyle(el).opacity === "1" && box.width > 20; }).length', 7)
        ->assertScript('getComputedStyle(document.querySelector("html")).scrollBehavior', 'auto')
        ->assertNoJavaScriptErrors();
});

test('with motion allowed the hero books drift, and are all there', function () {
    $page = visit($this->landing, $this->desktop)->wait(1.5);

    $page->assertScript('document.querySelectorAll(".landing-book").length', 7)
        ->assertScript('getComputedStyle(document.querySelector(".landing-book__float")).animationName', 'landing-float')
        ->assertScript('Array.from(document.querySelectorAll(".landing-book")).every((el) => getComputedStyle(el).opacity === "1")', true)
        ->assertNoJavaScriptErrors();
});

test('the hero has no call to action of its own: no links, no buttons, nothing to tab to; the header keeps Get started, and Sign in in the bar or the phone menu', function (array $options, bool $signInInBar) {
    $page = visit($this->landing, $options)->wait(1);

    $page->assertScript('document.querySelectorAll("[data-section=hero] a, [data-section=hero] button, [data-section=hero] [href], [data-section=hero] [tabindex]").length', 0)
        ->assertScript('document.querySelectorAll("header a[href$=\"/login\"]").length', 1)
        ->assertScript('document.querySelectorAll("header a[href$=\"/register\"]").length', 1)
        ->assertScript('(() => { const el = document.querySelector("header a[href$=\"/register\"]"); return el.getBoundingClientRect().height >= 44 && getComputedStyle(el).visibility === "visible"; })()', true)
        ->assertScript('(() => { const el = document.querySelector("header a[href$=\"/login\"]"); return getComputedStyle(el).display !== "none" && el.getBoundingClientRect().height >= 44; })()', $signInInBar)
        // Below 640px Sign in is in the phone menu instead (see LandingMenuTest).
        ->assertScript('document.querySelectorAll("#landing-menu a[href$=\"/login\"]").length', 1);
})->with([
    'desktop' => [['viewport' => ['width' => 1440, 'height' => 900]], true],
    'phone' => [['viewport' => ['width' => 390, 'height' => 844]], false],
]);

test('on the narrowest screens the header keeps Get started, the way in the hero used to offer', function () {
    visit($this->landing, ['viewport' => ['width' => 320, 'height' => 640]])->wait(1)
        ->assertScript('getComputedStyle(document.querySelector("header a[href$=\"/register\"]")).display !== "none"', true)
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
});

test('the eyebrow, the title and the description are centred in the page, on every screen and under reduced motion', function (array $options) {
    $page = visit($this->landing, $options)->wait(1.5);

    // The text itself, not its box: the middle of the lines' rectangles against the middle of the page (±2px), and the computed alignment.
    $centred = fn (string $selector): string => '(() => {
        const el = document.querySelector("'.$selector.'");
        const range = document.createRange();
        range.selectNodeContents(el);
        const box = range.getBoundingClientRect();

        return getComputedStyle(el).textAlign === "center" && Math.abs(box.left + box.width / 2 - document.documentElement.clientWidth / 2) <= 2 && box.width > 100;
    })()';

    $page->assertScript($centred('[data-section=hero] h1'), true)
        ->assertScript($centred('[data-section=hero] .landing-hero__copy p:nth-of-type(2)'), true)
        ->assertScript($centred('[data-section=hero] .landing-hero__copy p:nth-of-type(1)'), true)
        ->assertScript('getComputedStyle(document.querySelector("[data-section=hero] h1")).textAlign', 'center')
        ->assertScript('getComputedStyle(document.querySelector("[data-section=hero] .landing-hero__copy p:nth-of-type(2)")).textAlign', 'center')
        ->assertNoJavaScriptErrors();
})->with([
    'desktop' => fn () => [['viewport' => ['width' => 1440, 'height' => 900]]][0],
    'wide' => fn () => [['viewport' => ['width' => 1920, 'height' => 1080]]][0],
    'laptop' => fn () => [['viewport' => ['width' => 1024, 'height' => 768]]][0],
    'tablet' => fn () => [['viewport' => ['width' => 768, 'height' => 1024]]][0],
    'phone' => fn () => [['viewport' => ['width' => 390, 'height' => 844]]][0],
    'small phone' => fn () => [['viewport' => ['width' => 320, 'height' => 640]]][0],
    'desktop, reduced motion' => fn () => [['viewport' => ['width' => 1440, 'height' => 900], 'reducedMotion' => 'reduce']][0],
]);

test('seven books stand in the hero on a wide screen, five on a phone, all in the picture and none behind a word', function (array $options, int $visible) {
    $page = visit($this->landing, $options)->wait(1.5);

    // Every book's box (the 3D body, so its turn is in it) against every line of text, with 8px to spare.
    $behind = '(() => {
        const words = Array.from(document.querySelectorAll("[data-section=hero] .landing-hero__copy > *")).flatMap((el) => {
            const range = document.createRange();
            range.selectNodeContents(el);

            return Array.from(range.getClientRects());
        });
        const books = Array.from(document.querySelectorAll("[data-section=hero] .landing-book")).filter((el) => getComputedStyle(el).display !== "none").map((el) => el.querySelector(".book3d__body").getBoundingClientRect());
        const hits = (a, b) => a.left < b.right + 8 && a.right > b.left - 8 && a.top < b.bottom + 8 && a.bottom > b.top - 8;

        return books.filter((book) => words.some((word) => hits(book, word))).length;
    })()';

    $inPicture = '(() => {
        const books = Array.from(document.querySelectorAll("[data-section=hero] .landing-book")).filter((el) => getComputedStyle(el).display !== "none");

        return books.filter((el) => { const box = el.getBoundingClientRect(); return box.width > 20 && box.right > 0 && box.left < document.documentElement.clientWidth; }).length;
    })()';

    $page->assertScript('document.querySelectorAll("[data-section=hero] .landing-book").length', 7)
        ->assertScript($inPicture, $visible)
        ->assertScript($behind, 0)
        ->assertScript('Array.from(document.querySelectorAll("[data-section=hero] .landing-book")).filter((el) => getComputedStyle(el).display !== "none").every((el) => el.querySelector("img").complete && el.querySelector("img").naturalWidth > 0)', true);
})->with([
    'desktop' => fn () => [['viewport' => ['width' => 1440, 'height' => 900]], 7],
    'wide' => fn () => [['viewport' => ['width' => 1920, 'height' => 1080]], 7],
    'laptop' => fn () => [['viewport' => ['width' => 1280, 'height' => 720]], 7],
    'small laptop' => fn () => [['viewport' => ['width' => 1024, 'height' => 768]], 7],
    'tablet' => fn () => [['viewport' => ['width' => 768, 'height' => 1024]], 5],
    'phone' => fn () => [['viewport' => ['width' => 390, 'height' => 844]], 5],
    'small phone' => fn () => [['viewport' => ['width' => 320, 'height' => 640]], 5],
    'desktop, reduced motion' => fn () => [['viewport' => ['width' => 1440, 'height' => 900], 'reducedMotion' => 'reduce'], 7],
]);

test('the hero fits the first screen of a laptop, and the caption sits under the books', function () {
    $page = visit($this->landing, $this->desktop)->wait(1.5);

    $page->assertScript('document.querySelector("[data-section=hero]").getBoundingClientRect().bottom <= 900.5', true)
        ->assertScript('(() => { const caption = document.querySelector(".landing-hero__caption").getBoundingClientRect(); const stage = document.querySelector(".landing-stage").getBoundingClientRect(); return caption.top >= stage.bottom && caption.bottom < 900 && caption.height < 24; })()', true)
        ->assertSee('Popular right now:');
});

test('the hero does not shift while it loads or while the books arrive, with motion and without', function (array $options) {
    $page = visit($this->landing, $options)->wait(2.5);

    $page->script('window.__shift = 0; new PerformanceObserver((list) => list.getEntries().forEach((entry) => { if (!entry.hadRecentInput) window.__shift += entry.value; })).observe({ type: "layout-shift", buffered: true })');
    $page->wait(0.5)->assertScript('window.__shift < 0.01', true);
})->with([
    'desktop' => fn () => [['viewport' => ['width' => 1440, 'height' => 900]]][0],
    'phone' => fn () => [['viewport' => ['width' => 390, 'height' => 844]]][0],
    'desktop, reduced motion' => fn () => [['viewport' => ['width' => 1440, 'height' => 900], 'reducedMotion' => 'reduce']][0],
]);

test('on a wide screen the walkthrough pins its preview and swaps it as the statements pass', function () {
    $page = visit($this->landing, $this->desktop)->wait(1);

    $current = 'Array.from(document.querySelectorAll("[data-preview]")).findIndex((el) => el.hasAttribute("data-current"))';

    $page->assertScript('document.querySelector(".landing-walk").hasAttribute("data-live")', true)
        ->assertScript('getComputedStyle(document.querySelector(".landing-previews")).position', 'sticky');

    foreach ([2, 0, 3, 1] as $step) {
        $page->script("document.querySelectorAll('[data-step]')[{$step}].scrollIntoView({ block: 'center' })");
        $page->wait(0.8)
            ->assertScript($current, $step)
            ->assertScript('document.querySelectorAll("[data-step][data-current]").length', 1)
            ->assertScript('Array.from(document.querySelectorAll("[data-preview]")).filter((el) => getComputedStyle(el).opacity === "1").length', 1);
    }
});

test('on a phone every statement sits above its own preview and nothing is hidden', function () {
    $page = visit($this->landing, $this->phone)->wait(1);

    $page->assertScript('document.querySelector(".landing-walk").hasAttribute("data-live")', false)
        ->assertScript('Array.from(document.querySelectorAll("[data-preview]")).every((el) => getComputedStyle(el).opacity === "1" && getComputedStyle(el).position === "static")', true)
        ->assertScript('(() => { const top = (el) => el.getBoundingClientRect().top + scrollY; const steps = document.querySelectorAll("[data-step]"); const previews = document.querySelectorAll("[data-preview]"); return Array.from(steps).every((step, i) => top(step) < top(previews[i]) && (i === 3 || top(previews[i]) < top(steps[i + 1]))); })()', true);
});

test('the walkthrough shows every state at once under reduced motion', function () {
    $page = visit($this->landing, $this->still)->wait(1);

    $page->assertScript('Array.from(document.querySelectorAll("[data-preview]")).every((el) => getComputedStyle(el).opacity === "1" && el.getBoundingClientRect().height > 100)', true)
        ->assertScript('Array.from(document.querySelectorAll("[data-step]")).every((el) => getComputedStyle(el.querySelector("h3")).color === "rgb(255, 255, 255)")', true);
});

test('the page never scrolls sideways', function (array $options) {
    $page = visit($this->landing, $options)->wait(1);
    scrolledThrough($page);

    $page->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertScript('document.body.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertNoJavaScriptErrors();
})->with([
    'desktop' => fn () => [['viewport' => ['width' => 1440, 'height' => 900]]][0],
    'laptop' => fn () => [['viewport' => ['width' => 1024, 'height' => 768]]][0],
    'tablet' => fn () => [['viewport' => ['width' => 768, 'height' => 1024]]][0],
    'phone' => fn () => [['viewport' => ['width' => 390, 'height' => 844]]][0],
    'small phone' => fn () => [['viewport' => ['width' => 320, 'height' => 640]]][0],
    'desktop, reduced motion' => fn () => [['viewport' => ['width' => 1440, 'height' => 900], 'reducedMotion' => 'reduce']][0],
]);

test('the page passes the accessibility audit and throws no script errors', function (string $variant) {
    $options = match ($variant) {
        'desktop' => $this->desktop,
        'phone' => $this->phone,
        'reduced' => $this->still,
    };

    $page = visit($this->landing, $options)->wait(1);
    scrolledThrough($page);
    $page->wait(1);

    $page->assertSee('Frequently Asked Questions')->assertNoJavaScriptErrors()->assertNoAccessibilityIssues();
})->with(['desktop', 'phone', 'reduced']);

test('the audit also passes with an answer open', function () {
    $page = visit($this->landing, $this->desktop)->wait(1);

    $page->click('#faq-question-3')->wait(0.6)
        ->assertSee('Popularity blends their signals')->assertNoJavaScriptErrors()->assertNoAccessibilityIssues();
});

test('the page works without a catalog', function () {
    Media::query()->forceDelete();
    Cache::flush();

    visit($this->landing, $this->desktop)->wait(1)
        ->assertSee('Your Library.')->assertSee('Frequently Asked Questions')->assertDontSee('Top 10 on Bookflix today')
        ->assertNoJavaScriptErrors()->assertNoAccessibilityIssues();
});

test('the header links and the skip link reach the sections and the sign-in page', function () {
    $page = visit($this->landing, $this->desktop)->wait(1);

    $page->click('header nav a[href="#faq"]')->wait(1)
        ->assertScript('document.getElementById("faq").getBoundingClientRect().top < 200', true);

    // The header leaves at the FAQ (A1), so the way back to it is up the page.
    $page->script('window.scrollTo({ top: 0, behavior: "instant" })');
    $page->assertScript(browserUntil('!document.querySelector("body header").inert'), true)
        ->click('header a[href$="/login"]')->assertPathIs('/login');
});

test('the footer links the privacy policy on a phone and a desktop: visible, a full touch target, and it opens the policy', function (array $options) {
    $page = visit($this->landing, $options)->wait(1);

    $page->assertScript('(() => { const link = document.querySelector(\'footer a[href$="/privacy"]\'); link.scrollIntoView(); const box = link.getBoundingClientRect(); return box.height >= 44 && box.width > 0 && box.top >= 0 && box.bottom <= window.innerHeight && getComputedStyle(link).visibility === "visible"; })()', true)
        ->click('footer a[href$="/privacy"]')
        ->wait(1)
        ->assertPathIs('/privacy')
        ->assertSee('Privacy Policy')
        ->assertNoJavaScriptErrors();
})->with([
    'phone' => [['viewport' => ['width' => 375, 'height' => 667]]],
    'desktop' => [['viewport' => ['width' => 1280, 'height' => 800]]],
]);
