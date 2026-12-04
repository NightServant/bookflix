<?php

/*
 * The FAQ of A2 in a real browser: "What is Bookflix?" open on load, two independent columns from 1024px (three questions on the left,
 * two on the right), one card open across both columns, the keyboard, touch, and the audit with the default card open. What the page
 * contains is in tests/Feature/LandingTest.php.
 */

beforeEach(function () {
    popularStories(45);

    $this->landing = route('landing', absolute: false);
    $this->desktop = ['viewport' => ['width' => 1280, 'height' => 800]];
    $this->phone = ['viewport' => ['width' => 375, 'height' => 667]];

    $this->expanded = 'Array.from(document.querySelectorAll("[data-faq-button]")).map((button) => button.getAttribute("aria-expanded")).join(",")';
    $this->focusedId = 'document.activeElement.id';
    $this->rect = fn (string $id, string $side) => "Math.round(document.getElementById('{$id}').getBoundingClientRect().{$side})";
    $this->toFaq = 'window.scrollTo(0, document.getElementById("faq").offsetTop)';
});

test('"What is Bookflix?" is open on load, in the HTML and after Alpine boots', function () {
    $html = $this->get($this->landing)->getContent();

    expect(htmlQuery($html, '//button[@id="faq-question-0"][@aria-expanded="true"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@id="faq-answer-0"][@data-open]')->length)->toBe(1)
        ->and(htmlQuery($html, '//button[@id="faq-question-0"]//*[name()="svg"][contains(@class, "landing-faq__icon--open")]')->length)->toBe(1)
        ->and(htmlQuery($html, '//button[@data-faq-button][@aria-expanded="true"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@role="region"][@data-open]')->length)->toBe(1);

    $page = visit($this->landing, $this->desktop)->wait(1);
    $page->script($this->toFaq);

    $page->wait(0.4)->assertScript($this->expanded, 'true,false,false,false,false')
        ->assertScript('document.getElementById("faq-answer-0").getBoundingClientRect().height > 40', true)
        ->assertScript('getComputedStyle(document.getElementById("faq-answer-0")).visibility', 'visible')
        ->assertScript('getComputedStyle(document.getElementById("faq-answer-1")).visibility', 'hidden')
        ->assertNoJavaScriptErrors();
});

test('from 1024px the FAQ is two independent flex columns: three questions left, two right', function (int $width, int $height) {
    $page = visit($this->landing, ['viewport' => ['width' => $width, 'height' => $height]])->wait(1);
    $page->script($this->toFaq);
    $page->wait(0.4);

    $columns = 'Array.from(document.querySelectorAll("[data-faq-column]"))';

    $page->assertScript("{$columns}.length", 2)
        ->assertScript("{$columns}.map((column) => Array.from(column.querySelectorAll('[data-faq-button]')).map((button) => button.id.replace('faq-question-', '')).join('')).join('|')", '012|34')
        ->assertScript("{$columns}.every((column) => getComputedStyle(column).display === 'flex' && getComputedStyle(column).flexDirection === 'column')", true)
        ->assertScript("Math.abs({$columns}[0].getBoundingClientRect().top - {$columns}[1].getBoundingClientRect().top) <= 1", true)
        ->assertScript("{$columns}[0].getBoundingClientRect().left < {$columns}[1].getBoundingClientRect().left", true);

    // Closing question 0 and opening question 1 change the left column only: the right column and its cards stay put.
    $height = fn (int $column) => $page->script("Math.round({$columns}[{$column}].getBoundingClientRect().height)");
    $right = fn () => [$height(1), $page->script(($this->rect)('faq-question-3', 'top')), $page->script(($this->rect)('faq-question-4', 'top'))];
    [$before, $openLeft] = [$right(), $height(0)];

    $page->click('#faq-question-0')->wait(0.6)->assertScript($this->expanded, 'false,false,false,false,false');
    $closedLeft = $height(0);
    expect($right())->toBe($before)->and($closedLeft)->toBeLessThan($openLeft);

    $page->click('#faq-question-1')->wait(0.6)->assertScript($this->expanded, 'false,true,false,false,false');
    expect($right())->toBe($before)->and($height(0))->toBeGreaterThan($closedLeft);
})->with(['1024×768' => [1024, 768], '1280×800' => [1280, 800]]);

test('below 1024px the FAQ is one column in question order', function (int $width, int $height) {
    $page = visit($this->landing, ['viewport' => ['width' => $width, 'height' => $height]])->wait(1);
    $page->script($this->toFaq);
    $page->wait(0.4);

    $buttons = 'Array.from(document.querySelectorAll("[data-faq-button]")).map((button) => button.getBoundingClientRect())';

    $page->assertScript("{$buttons}.every((rect, index, all) => Math.abs(rect.left - all[0].left) <= 1)", true)
        ->assertScript("{$buttons}.every((rect, index, all) => index === 0 || rect.top > all[index - 1].top)", true)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
})->with(['1023×768' => [1023, 768], '375×667' => [375, 667]]);

test('one card is open at a time across both columns, and clicking the open card closes it', function () {
    $page = visit($this->landing, $this->desktop)->wait(1);
    $page->script($this->toFaq);

    $page->wait(0.4)->assertScript($this->expanded, 'true,false,false,false,false')
        ->click('#faq-question-3')->wait(0.6)->assertScript($this->expanded, 'false,false,false,true,false')
        ->assertScript('document.querySelector("#faq-question-0 svg").classList.contains("landing-faq__icon--open")', false)
        ->assertScript('document.querySelector("#faq-question-3 svg").classList.contains("landing-faq__icon--open")', true)
        ->click('#faq-question-1')->wait(0.6)->assertScript($this->expanded, 'false,true,false,false,false')
        ->assertScript('getComputedStyle(document.getElementById("faq-answer-3")).visibility', 'hidden')
        ->click('#faq-question-1')->wait(0.6)->assertScript($this->expanded, 'false,false,false,false,false')
        ->click('#faq-question-0')->wait(0.6)->assertScript($this->expanded, 'true,false,false,false,false')
        ->click('#faq-question-4')->wait(0.6)->assertScript($this->expanded, 'false,false,false,false,true')
        ->assertSee('Your profile and your library start out private')
        ->assertNoJavaScriptErrors();
});

test('the keyboard works: Enter and Space toggle, arrows move across the columns in order, focus shows the token ring', function () {
    $page = visit($this->landing, $this->desktop)->wait(1);
    $page->script($this->toFaq);
    $page->script('document.getElementById("faq-question-0").focus()');

    $page->wait(0.4)->keys('#faq-question-0', 'Space')->wait(0.6)->assertScript($this->expanded, 'false,false,false,false,false')
        ->keys('#faq-question-0', 'Enter')->wait(0.6)->assertScript($this->expanded, 'true,false,false,false,false')
        ->keys('#faq-question-0', 'ArrowDown')->assertScript($this->focusedId, 'faq-question-1')
        ->keys('#faq-question-1', 'ArrowDown')->assertScript($this->focusedId, 'faq-question-2')
        ->keys('#faq-question-2', 'ArrowDown')->assertScript($this->focusedId, 'faq-question-3')
        ->assertScript($this->expanded, 'true,false,false,false,false')
        ->keys('#faq-question-3', 'ArrowUp')->assertScript($this->focusedId, 'faq-question-2')
        ->keys('#faq-question-2', 'End')->assertScript($this->focusedId, 'faq-question-4')
        ->keys('#faq-question-4', 'ArrowDown')->assertScript($this->focusedId, 'faq-question-0')
        ->keys('#faq-question-0', 'End')->keys('#faq-question-4', 'Home')->assertScript($this->focusedId, 'faq-question-0');

    // The focused button shows the token ring (accent-electric box-shadow), never the browser's default outline.
    $page->keys('#faq-question-0', 'ArrowDown')
        ->assertScript('getComputedStyle(document.activeElement).boxShadow.includes("rgb(64, 97, 231)")', true)
        ->assertScript('getComputedStyle(document.activeElement).outlineStyle', 'none');

    // Every question is a real <button> over a region it names.
    $page->assertScript('Array.from(document.querySelectorAll("[data-faq-button]")).every((button) => {
        const panel = document.getElementById(button.getAttribute("aria-controls"));

        return button.tagName === "BUTTON" && panel?.getAttribute("role") === "region" && panel.getAttribute("aria-labelledby") === button.id;
    })', true)->assertNoJavaScriptErrors();
});

test('touch works: a tap opens a card and a second tap closes it', function () {
    $page = visit($this->landing, $this->phone + ['hasTouch' => true, 'isMobile' => true])->wait(1);
    $page->script($this->toFaq);
    $page->script('document.getElementById("faq-question-2").scrollIntoView({ block: "center" })');
    $page->wait(0.4);

    $tap = fn () => $page->script('(() => {
        const button = document.getElementById("faq-question-2");
        const rect = button.getBoundingClientRect();
        const at = { pointerType: "touch", isPrimary: true, clientX: rect.left + rect.width / 2, clientY: rect.top + rect.height / 2, bubbles: true };
        button.dispatchEvent(new PointerEvent("pointerdown", at));
        button.dispatchEvent(new PointerEvent("pointerup", at));
        button.click();
    })()');

    $tap();
    $page->wait(0.6)->assertScript($this->expanded, 'false,false,true,false,false')
        ->assertScript('getComputedStyle(document.getElementById("faq-answer-2")).visibility', 'visible');

    $tap();
    $page->wait(0.6)->assertScript($this->expanded, 'false,false,false,false,false')->assertNoJavaScriptErrors();
});

test('the page passes the accessibility audit with the default card open', function (array $viewport) {
    $page = visit($this->landing, $viewport)->wait(1);
    $page->script($this->toFaq);

    $page->wait(0.6)->assertScript($this->expanded, 'true,false,false,false,false')
        ->assertNoJavaScriptErrors()->assertNoAccessibilityIssues();
})->with(['desktop' => [['viewport' => ['width' => 1280, 'height' => 800]]], 'phone' => [['viewport' => ['width' => 375, 'height' => 667]]]]);
