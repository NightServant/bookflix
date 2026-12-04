<?php

beforeEach(function () {
    $this->path = componentPage(<<<'BLADE'
        <div x-data="{ clicks: 0 }" class="flex flex-wrap items-start gap-4">
            <x-cta href="/_test/elsewhere" data-test="link">Start reading</x-cta>
            <x-cta variant="secondary" data-test="button" @click="clicks++">Browse the catalog</x-cta>
            <p data-test="clicks" x-text="clicks">0</p>
        </div>
        BLADE);
});

test('a cta link and button pass the shared acceptance checks and take Enter and Space', function () {
    assertComponentAcceptance($this->path, function ($page) {
        $page->keys('@button', 'Enter')
            ->assertSeeIn('@clicks', '1')
            ->keys('@button', 'Space')
            ->assertSeeIn('@clicks', '2')
            ->keys('@button', 'Shift+Tab')
            ->assertScript('document.activeElement.getAttribute("data-test")', 'link')
            ->assertScript('/[1-9]\\d*px/.test(getComputedStyle(document.activeElement).boxShadow)', true);
    });
});

test('the cta is red, 16px, padded 20px by 8px, flat and 44px tall', function () {
    visit($this->path)
        ->assertScript('(() => { const s = getComputedStyle(document.querySelector("[data-test=link]")); return [s.fontSize, s.fontWeight, s.paddingLeft, s.paddingTop, s.backgroundColor, s.minHeight].join("|"); })()', '16px|500|20px|8px|rgb(229, 9, 20)|44px')
        ->assertScript('document.querySelector("[data-test=link]").getBoundingClientRect().height', 44)
        ->assertScript('/[1-9]\\d*px/.test(getComputedStyle(document.querySelector("[data-test=link]")).boxShadow)', false)
        ->assertScript('getComputedStyle(document.querySelector("[data-test=button]")).backgroundColor !== "rgb(229, 9, 20)"', true);
});

test('an icon is 20px, sits one 10px gap from the label, and an icon-only cta is a 44px square', function () {
    $path = componentPage(<<<'BLADE'
        <div class="flex flex-wrap items-start gap-4">
            <x-cta icon="book-open" href="/_test/go" data-test="lead">Start reading</x-cta>
            <x-cta variant="secondary" icon="x-mark" aria-label="Clear" data-test="only" />
            <x-cta variant="danger" icon="trash" data-test="danger">Deactivate</x-cta>
        </div>
        BLADE);

    visit($path)->wait(1)
        ->assertScript('(() => { const r = document.querySelector("[data-test=lead] svg").getBoundingClientRect(); return [r.width, r.height].join("x"); })()', '20x20')
        ->assertScript('getComputedStyle(document.querySelector("[data-test=lead]")).columnGap', '10px')
        ->assertScript('(() => { const r = document.querySelector("[data-test=only]").getBoundingClientRect(); return [r.width, r.height].join("x"); })()', '44x44')
        ->assertScript('getComputedStyle(document.querySelector("[data-test=danger]")).backgroundColor !== "rgb(229, 9, 20)"', true)
        ->hover('@lead')->wait(0.4)
        ->assertScript('getComputedStyle(document.querySelector("[data-test=lead]")).boxShadow.includes("229, 9, 20")', true)
        ->hover('@only')->wait(0.4)
        ->assertScript('getComputedStyle(document.querySelector("[data-test=only]")).boxShadow.includes("229, 9, 20")', false);
});

test('the outline cta is a hairline border on no fill, with the ink label', function () {
    $path = componentPage(<<<'BLADE'
        <div class="flex flex-wrap items-start gap-4 bg-canvas p-4">
            <x-cta variant="outline" icon="arrows-right-left" data-test="outline">Compare</x-cta>
        </div>
        BLADE);

    visit($path)->wait(1)
        ->assertScript('getComputedStyle(document.querySelector("[data-test=outline]")).borderTopColor', 'rgb(65, 65, 65)')
        ->assertScript('getComputedStyle(document.querySelector("[data-test=outline]")).backgroundColor', 'rgba(0, 0, 0, 0)')
        ->assertScript('document.querySelector("[data-test=outline]").getBoundingClientRect().height', 44)
        ->hover('@outline')->wait(0.4)
        ->assertScript('getComputedStyle(document.querySelector("[data-test=outline]")).boxShadow.includes("229, 9, 20")', false);
});
