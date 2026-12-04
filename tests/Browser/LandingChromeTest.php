<?php

/*
 * The landing chrome in a real browser (A1, C4): the header leaves once the FAQ reaches it and returns above, without moving the page, at
 * once under reduced motion, with nothing left to tab to while it is gone; anchors land below it. The sticky Get started for guests on phones
 * is checked in the same file.
 */

beforeEach(function () {
    popularStories(45);

    $this->landing = route('landing', absolute: false);
    $this->desktop = ['viewport' => ['width' => 1280, 'height' => 800]];
    $this->phone = ['viewport' => ['width' => 375, 'height' => 667]];

    $this->header = 'document.querySelector("body header")';
    $this->shown = '(() => { const h = document.querySelector("body header"); return getComputedStyle(h).opacity === "1" && !h.inert && h.getBoundingClientRect().bottom > 0; })()';
    $this->hidden = '(() => { const h = document.querySelector("body header"); return getComputedStyle(h).opacity === "0" && h.inert && h.getBoundingClientRect().bottom <= 0; })()';
    $this->toFaq = 'window.scrollTo({ top: document.getElementById("faq").offsetTop, behavior: "instant" })';
    $this->toClosing = 'window.scrollTo({ top: document.getElementById("closing").offsetTop, behavior: "instant" })';
    $this->center = fn (string $selector): string => 'document.querySelector('.json_encode($selector).').scrollIntoView({ block: "center", behavior: "instant" })';
});

test('the header shows over every section above the FAQ, is gone over the FAQ and the closing section, and returns', function (array $options) {
    $page = visit($this->landing, $options + ['reducedMotion' => 'reduce'])->wait(1);

    foreach (['[data-section="hero"]', '#top-10', '[data-section="scattered"]', '#together'] as $section) {
        $page->script(($this->center)($section));
        $page->assertScript(browserUntil($this->shown), true);
    }

    $page->script($this->toFaq);
    $page->assertScript(browserUntil($this->hidden), true);
    $page->script($this->toClosing);
    $page->assertScript(browserUntil($this->hidden), true);

    $page->script('window.scrollTo({ top: document.getElementById("together").offsetTop + document.getElementById("together").offsetHeight - window.innerHeight, behavior: "instant" })');
    $page->assertScript(browserUntil($this->shown), true)->assertNoJavaScriptErrors();
})->with([
    'desktop 1280' => fn () => ['viewport' => ['width' => 1280, 'height' => 800]],
    'phone 375' => fn () => ['viewport' => ['width' => 375, 'height' => 667]],
]);

test('toggling the header shifts nothing', function () {
    $page = visit($this->landing, $this->desktop)->wait(2);
    $marks = 'JSON.stringify([document.documentElement.scrollHeight, document.getElementById("together").offsetTop, document.getElementById("faq").offsetTop])';
    $before = $page->script($marks);

    $page->script('window.__shift = 0; new PerformanceObserver((list) => list.getEntries().forEach((entry) => { if (!entry.hadRecentInput) window.__shift += entry.value; })).observe({ type: "layout-shift" })');
    $page->script($this->toFaq);
    $page->assertScript(browserUntil($this->hidden), true);
    $page->script('window.scrollTo({ top: 0, behavior: "instant" })');
    $page->assertScript(browserUntil($this->shown), true)
        ->wait(0.5)
        ->assertScript($marks, $before)
        ->assertScript('window.__shift < 0.01', true);
});

test('with reduced motion the header switches at once', function () {
    $page = visit($this->landing, $this->desktop + ['reducedMotion' => 'reduce'])->wait(1);

    $page->assertScript('getComputedStyle('.$this->header.').transitionDuration', '0s');
    $page->script($this->toFaq);
    $page->assertScript('new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(() => resolve(getComputedStyle(document.querySelector("body header")).opacity))))', '0');
});

test('in-page links land below the header, and the FAQ link lands where the header is gone', function () {
    $page = visit($this->landing, $this->desktop + ['reducedMotion' => 'reduce'])->wait(1);
    $height = 'document.querySelector("body header").getBoundingClientRect().height';

    foreach (['#top-10', '#together'] as $anchor) {
        $page->script('window.scrollTo({ top: 0, behavior: "instant" })');
        $page->assertScript(browserUntil($this->shown), true)
            ->click('header nav a[href="'.$anchor.'"]')->wait(0.5)
            ->assertScript('document.querySelector('.json_encode($anchor).').getBoundingClientRect().top >= '.$height.' - 1', true)
            ->assertScript($this->shown, true);
    }

    $page->script('window.scrollTo({ top: 0, behavior: "instant" })');
    $page->assertScript(browserUntil($this->shown), true)
        ->click('header nav a[href="#faq"]');
    $page->assertScript(browserUntil($this->hidden), true)
        ->assertScript('(() => { const top = document.getElementById("faq").getBoundingClientRect().top; return top >= 60 && top <= 70; })()', true);
});

test('a reload in the middle of the FAQ starts with the header hidden, and scrolling up brings it back', function () {
    $page = visit($this->landing, $this->desktop + ['reducedMotion' => 'reduce'])->wait(1);
    $page->script($this->toFaq);
    $page->assertScript(browserUntil($this->hidden), true);

    $page->script('window.location.reload()');
    $page->wait(2)->script('window.scrollTo({ top: document.getElementById("faq").offsetTop + 200, behavior: "instant" })');
    $page->assertScript(browserUntil($this->hidden), true);
    $page->script('window.scrollTo({ top: 0, behavior: "instant" })');
    $page->assertScript(browserUntil($this->shown), true);
});

test('the hidden header leaves nothing to tab to', function () {
    $page = visit($this->landing, $this->desktop + ['reducedMotion' => 'reduce'])->wait(1);
    $page->script($this->toFaq);

    $page->assertScript(browserUntil($this->hidden), true)
        ->assertScript('Array.from(document.querySelectorAll("body header a, body header button")).every((el) => el.closest("[inert]") !== null)', true);
});
