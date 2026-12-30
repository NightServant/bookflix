<?php

use App\Models\CreatorApplication;

/*
 * "Publish on Bookflix" in a real browser: it fits, every field has its label, a mistake is said by its field with the focus there, and a sent
 * application cannot be sent again with the back button.
 */

test('the form fits at every width and every field has a label', function (int $width, int $height) {
    $page = visit('/publish', ['viewport' => ['width' => $width, 'height' => $height]])
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertScript('[...document.querySelectorAll("main form input:not([type=hidden]), main form textarea")].every((field) => field.labels.length === 1)', true)
        ->assertScript('[...document.querySelectorAll("main form input:not([type=hidden]):not([type=checkbox]), main form textarea, main form button")].every((field) => field.getBoundingClientRect().height >= 44)', true);

    $page->script('document.querySelector("main form [type=submit]").scrollIntoView({ block: "center" })');
    $page->wait(0.3)
        // Nothing lies over the button: a phone's own Get started bar is not on this page.
        ->assertScript('(() => { const box = document.querySelector("main form [type=submit]").getBoundingClientRect(); return document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2).closest("button")?.type })()', 'submit')
        ->assertNoJavaScriptErrors();
})->with([[375, 667], [768, 1024], [1280, 800]]);

test('an empty form says what is missing by each field and puts the focus on the first', function () {
    visit('/publish', ['viewport' => ['width' => 375, 'height' => 667]])
        ->click('main form [type=submit]')->wait(1)
        ->assertPathIs('/publish')
        ->assertScript('document.activeElement.name', 'name')
        ->assertScript('[...document.querySelectorAll("main form [aria-invalid=true]")].map((field) => field.name).join()', 'name,email,works,rights_held,confirm')
        ->assertScript('[...document.querySelectorAll("main form [aria-invalid=true]")].every((field) => document.getElementById(field.getAttribute("aria-describedby").split(" ").pop()).textContent.trim() !== "")', true);

    expect(CreatorApplication::count())->toBe(0);
});

test('a sent application lands on the thank-you page, and back gives an empty form', function () {
    $page = visit('/publish', ['viewport' => ['width' => 1280, 'height' => 800]])
        ->type('name', 'Alex Example')->type('email', 'alex@example.com')->type('works', 'A webcomic')->type('rights_held', 'I own all rights')
        ->check('confirm')
        ->click('main form [type=submit]')->wait(1)
        ->assertPathIs('/publish/thanks')->assertScript('document.querySelector("main h1").textContent', 'Thanks, We Have Your Application');

    $page->script('history.back()');
    $page->wait(1)->assertPathIs('/publish')
        ->assertScript('[...document.querySelectorAll("main form input:not([type=hidden]):not([type=checkbox]), main form textarea")].every((field) => field.value === "") && ! document.querySelector("[name=confirm]").checked', true);

    expect(CreatorApplication::count())->toBe(1);
});
