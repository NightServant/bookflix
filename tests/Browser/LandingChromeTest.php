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

/*
 * The sticky Get started for guests on phones (C4).
 */

test('Get started is visible without scrolling', function (array $options) {
    $page = visit($this->landing, $options)->wait(1);

    $page->assertScript('Array.from(document.querySelectorAll(\'body header a[href$="/register"]\')).some((link) => {
        const box = link.getBoundingClientRect();

        return box.top >= 0 && box.bottom <= window.innerHeight && box.height >= 44 && getComputedStyle(link).visibility === "visible" && box.width > 0;
    })', true);
})->with(['phone 375×667' => [['viewport' => ['width' => 375, 'height' => 667]]], 'desktop 1280×800' => [['viewport' => ['width' => 1280, 'height' => 800]]]]);

test('a guest on a phone has a sticky Get started along the bottom edge that respects the safe area, and a wider screen does not', function () {
    $sticky = 'document.querySelector(\'[data-test="sticky-cta"]\')';

    $page = visit($this->landing, $this->phone + ['reducedMotion' => 'reduce'])->wait(1);
    $page->script('window.scrollTo({ top: 600, behavior: "instant" })');

    $page->assertScript("Math.round({$sticky}.getBoundingClientRect().bottom) === window.innerHeight", true)
        ->assertScript("Math.round({$sticky}.getBoundingClientRect().width) === window.innerWidth", true)
        ->assertScript("getComputedStyle({$sticky}).opacity", '1')
        ->assertScript("{$sticky}.inert", false)
        ->assertScript("parseFloat(getComputedStyle({$sticky}).paddingBottom) >= 12", true)
        ->assertScript("{$sticky}.className.includes('env(safe-area-inset-bottom)')", true)
        ->assertScript("{$sticky}.querySelector('a').getAttribute('href').endsWith('/register')", true)
        ->assertScript("{$sticky}.querySelector('a').getBoundingClientRect().height >= 44", true)
        ->assertScript('parseFloat(getComputedStyle(document.documentElement).scrollPaddingBottom) >= 72', true)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors();

    foreach ([[768, 1024], [1280, 800]] as [$width, $height]) {
        $page = visit($this->landing, ['viewport' => ['width' => $width, 'height' => $height]])->wait(1);
        $page->assertScript("getComputedStyle({$sticky}).display", 'none')
            ->assertScript('parseFloat(getComputedStyle(document.documentElement).scrollPaddingBottom) || 0', 0);
    }
});

test('the sticky Get started leaves with the header at the FAQ and the closing section, and returns above', function () {
    $sticky = 'document.querySelector(\'[data-test="sticky-cta"]\')';
    $gone = "(() => { const bar = {$sticky}; return bar.inert && getComputedStyle(bar).opacity === '0' && bar.getBoundingClientRect().top >= window.innerHeight - 1; })()";
    $there = "(() => { const bar = {$sticky}; return ! bar.inert && getComputedStyle(bar).opacity === '1'; })()";

    $page = visit($this->landing, $this->phone + ['reducedMotion' => 'reduce'])->wait(1);

    $page->script(($this->center)('#together'));
    $page->assertScript(browserUntil($there), true);

    $page->script($this->toFaq);
    $page->assertScript(browserUntil($gone), true)->assertScript($this->hidden, true);

    $page->script($this->toClosing);
    $page->assertScript(browserUntil($gone), true);

    $page->script(($this->center)('#together'));
    $page->assertScript(browserUntil($there), true)->assertScript($this->shown, true);
});

test('the sticky Get started never covers a control the reader can reach, and sits under the menu drawer', function () {
    $page = visit($this->landing, $this->phone + ['reducedMotion' => 'reduce'])->wait(1);

    // Bring each control up from just below the window the way Tab does in Safari and Firefox (to the nearest edge), then focus it. While the bar
    // is on screen, the scroll padding must leave the control above the bar's top edge. On this page that is the FAQ's first questions, coming
    // up from below; from the FAQ on the bar is gone. The controls checked are returned, so the test cannot pass by checking nothing.
    $result = $page->script('(async () => {
        const bar = document.querySelector(\'[data-test="sticky-cta"]\');
        const frame = () => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
        const covered = [];
        const checked = [];

        for (const control of document.querySelectorAll("main a[href], main button")) {
            if (control.getClientRects().length === 0 || control.closest("[inert], [aria-hidden=true]")) {
                continue;
            }

            window.scrollTo({ top: window.scrollY + control.getBoundingClientRect().top - window.innerHeight + 10, behavior: "instant" });
            await frame();
            control.scrollIntoView({ block: "nearest", behavior: "instant" });
            control.focus({ preventScroll: true });
            await frame();

            if (bar.inert) {
                continue;
            }

            checked.push(control.id || control.textContent.trim().slice(0, 40));

            if (control.getBoundingClientRect().bottom > bar.getBoundingClientRect().top + 1) {
                covered.push(control.id || control.textContent.trim().slice(0, 40));
            }
        }

        return { checked, covered };
    })()');

    expect($result['covered'])->toBe([])->and($result['checked'])->toContain('faq-question-0');

    // With the drawer open the bar is hidden from the keyboard and screen readers, and stacks under it.
    $page->script('window.scrollTo({ top: 0, behavior: "instant" })');
    $page->click('[data-test="landing-menu-button"]')
        ->assertScript(browserUntil('getComputedStyle(document.getElementById("landing-menu")).display !== "none" && document.getElementById("landing-menu").contains(document.activeElement)'), true)
        ->assertScript('document.querySelector(\'[data-test="sticky-cta"]\').closest("[inert], [aria-hidden=true]") !== null', true)
        ->assertScript('Number(getComputedStyle(document.querySelector(\'[data-test="sticky-cta"]\')).zIndex) < Number(getComputedStyle(document.getElementById("landing-menu")).zIndex)', true);
});
