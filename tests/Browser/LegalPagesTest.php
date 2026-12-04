<?php

use App\Models\User;

/*
 * The privacy policy and the terms in a real browser: no script errors, the accessibility audit, and the "On this page" links landing
 * below the fixed header. The deactivate dialog that links the policy fits a 320px screen (its two buttons used to push it 16px wide).
 */

test('the legal pages pass the audit and their contents links land below the header', function (string $path, string $anchor) {
    $page = visit($path, ['viewport' => ['width' => 1280, 'height' => 800], 'reducedMotion' => 'reduce'])->wait(1);

    $page->assertSee($path === '/privacy' ? 'Privacy Policy' : 'Terms of Use')
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues()
        ->click('nav[aria-label="On this page"] a[href="#'.$anchor.'"]')
        ->wait(0.5)
        ->assertScript('(() => { const top = document.getElementById("'.$anchor.'").getBoundingClientRect().top; const header = document.querySelector("header").getBoundingClientRect().bottom; return top >= header - 1 && top < 200; })()', true);
})->with([
    'privacy' => ['/privacy', 'deactivation'],
    'terms' => ['/terms', 'copyright'],
]);

test('the deactivate dialog fits a phone screen and links what happens to the data', function (int $width) {
    $this->actingAs(User::factory()->create());

    $page = visit(route('settings.edit'), ['viewport' => ['width' => $width, 'height' => 667], 'reducedMotion' => 'reduce'])->wait(1);

    $page->click('[data-test=deactivate-account-button]')
        ->wait(0.8)
        ->assertScript('(() => { const dialog = [...document.querySelectorAll("dialog")].find((d) => d.open); const box = dialog.getBoundingClientRect(); return box.left >= 0 && box.right <= window.innerWidth; })()', true)
        ->assertScript('[...document.querySelectorAll("dialog")].find((d) => d.open).querySelector(\'a[href$="/privacy#deactivation"]\') !== null', true)
        ->assertNoJavaScriptErrors();
})->with([320, 375]);
