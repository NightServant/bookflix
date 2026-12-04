<?php

use App\Models\User;

/*
 * The one settings page in a real browser (A3): the summary column beside the sections from 1024px and under them below that; Profile and
 * Security one card each and the other sections a card per group, all in one column, with fields a standard width (P4-R19);
 * the sticky bar of section links stays at the top and marks the section in view; a link, an anchor in the address and an old settings URL
 * each land on their section below the bar; deactivation still asks for the password; the page passes the shared checks and never scrolls
 * sideways; and every card has the Profile page's surface except the Profile section's, which is bare (P4-R21).
 */

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->current = 'document.querySelector("nav[aria-label=Settings] a[aria-current=true]")?.hash';
    $this->navBottom = 'document.querySelector("nav[aria-label=Settings]").getBoundingClientRect().bottom';
});

dataset('wide', [
    '1280' => [['viewport' => ['width' => 1280, 'height' => 800]]],
    '1024' => [['viewport' => ['width' => 1024, 'height' => 768]]],
]);

/**
 * A script that is true once the section `$id` has landed below the sticky bar, never under it: just below it, or (for a short last section the
 * page cannot scroll that far) in view with the page at its end.
 */
function landedOn(string $id): string
{
    $top = 'document.getElementById("'.$id.'").getBoundingClientRect().top';
    $bar = 'document.querySelector("nav[aria-label=Settings]").getBoundingClientRect().bottom';
    $atEnd = 'Math.ceil(window.scrollY + window.innerHeight) >= document.documentElement.scrollHeight - 1';

    return browserUntil("{$top} >= {$bar} - 2 && ({$top} - {$bar} < 48 || ({$atEnd} && {$top} < window.innerHeight / 2))");
}

test('from 1024px the summary sits beside the sections, 360px wide; the sections stack in order', function (array $viewport) {
    $page = visit(route('settings.edit'), $viewport)->wait(1);

    $page->assertScript('Math.round(document.querySelector("aside[aria-label=Summary]").getBoundingClientRect().width)', 360)
        ->assertScript('document.querySelector("aside[aria-label=Summary]").getBoundingClientRect().left > document.getElementById("profile").getBoundingClientRect().right', true)
        ->assertScript('Math.abs(document.querySelector("aside[aria-label=Summary]").getBoundingClientRect().top - document.querySelector("nav[aria-label=Settings]").getBoundingClientRect().top) < 2', true)
        ->assertScript('[...document.querySelectorAll("[data-settings-section]")].map((section) => section.id).join()', 'profile,reading,privacy,security,account')
        ->assertScript('[...document.querySelectorAll("[data-settings-section]")].every((section, index, all) => index === 0 || section.getBoundingClientRect().top > all[index - 1].getBoundingClientRect().bottom)', true)
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues();
})->with('wide');

test('on a phone the summary comes after the sections, full width', function () {
    $page = visit(route('settings.edit'), ['viewport' => ['width' => 375, 'height' => 667]])->wait(1);

    $page->assertScript('document.querySelector("aside[aria-label=Summary]").getBoundingClientRect().top > document.getElementById("account").getBoundingClientRect().bottom', true)
        ->assertScript('Math.round(document.querySelector("aside[aria-label=Summary]").getBoundingClientRect().width) === Math.round(document.getElementById("profile").getBoundingClientRect().width)', true)
        ->assertNoAccessibilityIssues();
});

test('the bar of section links stays at the top and marks the section in view', function (array $viewport) {
    $page = visit(route('settings.edit'), $viewport)->wait(1);

    $page->assertScript(browserUntil($this->current.' === "#profile"'), true);

    $page->script('window.scrollTo(0, document.getElementById("security").getBoundingClientRect().top + window.scrollY - 80)');
    $page->assertScript(browserUntil($this->current.' === "#security"'), true)
        ->assertScript('(() => { const top = document.querySelector("nav[aria-label=Settings]").getBoundingClientRect().top; return top >= 0 && top <= 64; })()', true);

    $page->script('window.scrollTo(0, document.getElementById("profile").getBoundingClientRect().top + window.scrollY - 80)');
    $page->assertScript(browserUntil($this->current.' === "#profile"'), true);

    // At the very end the short last section is marked.
    $page->script('window.scrollTo(0, document.documentElement.scrollHeight)');
    $page->assertScript(browserUntil($this->current.' === "#account"'), true);
})->with([
    '1280' => [['viewport' => ['width' => 1280, 'height' => 800]]],
    '375' => [['viewport' => ['width' => 375, 'height' => 667]]],
]);

test('a link in the bar lands its section just below the bar and marks it', function (array $viewport) {
    $page = visit(route('settings.edit'), $viewport)->wait(1);

    foreach (['privacy', 'account', 'reading'] as $id) {
        $page->click('nav[aria-label=Settings] a[href="#'.$id.'"]')
            ->assertScript(landedOn($id), true)
            ->assertScript(browserUntil($this->current.' === "#'.$id.'"'), true);
    }
})->with([
    '1280' => [['viewport' => ['width' => 1280, 'height' => 800]]],
    '375' => [['viewport' => ['width' => 375, 'height' => 667]]],
]);

test('an anchor in the address and an old settings URL each open on their section', function () {
    $page = visit(route('home'), ['viewport' => ['width' => 1280, 'height' => 800]])->wait(1);

    $page->script("location.assign(location.origin + '/settings#privacy')");
    $page->assertScript(browserUntil('location.pathname === "/settings" && document.readyState === "complete"'), true)
        ->assertScript(landedOn('privacy'), true)
        ->assertScript(browserUntil($this->current.' === "#privacy"'), true);

    $page->script("location.assign(location.origin + '/settings/security')");
    $page->assertScript(browserUntil('location.pathname === "/settings" && location.hash === "#security" && document.readyState === "complete"'), true)
        ->assertScript(landedOn('security'), true);
});

test('deactivating asks for the password: a wrong one is refused inline, and Escape gives focus back', function () {
    $page = visit(route('settings.edit'), ['viewport' => ['width' => 1280, 'height' => 800]])->wait(1);
    $button = 'document.querySelector("[data-test=deactivate-account-button]")';

    $page->script($button.'.scrollIntoView({ block: "center" })');
    $page->click('[data-test=deactivate-account-button]')
        ->assertScript(browserUntil('document.querySelector("dialog[data-modal=confirm-account-deactivation]").open'), true)
        ->type('dialog[data-modal=confirm-account-deactivation] input[type=password]', 'not-the-password')
        ->click('[data-test=confirm-deactivate-account-button]')
        ->assertScript(browserUntil('document.querySelector("dialog[data-modal=confirm-account-deactivation] [data-flux-error]")?.innerText.trim().length > 0'), true)
        ->assertNoAccessibilityIssues();

    $page->keys('dialog[data-modal=confirm-account-deactivation] input[type=password]', 'Escape');
    $page->assertScript(browserUntil('! document.querySelector("dialog[data-modal=confirm-account-deactivation]").open'), true)
        ->assertScript(browserUntil('document.activeElement === '.$button), true);

    expect($this->user->refresh()->deactivated_at)->toBeNull();
});

test('the page never scrolls sideways', function (int $width) {
    visit(route('settings.edit'), ['viewport' => ['width' => $width, 'height' => 800]])->wait(1)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors();
})->with([320, 375, 1440]);

test('every settings card but Profile\'s has the Profile page surface; Profile\'s has none', function () {
    $page = visit(route('profile.show'), ['viewport' => ['width' => 1280, 'height' => 800]])->wait(1);
    $surface = $page->script('getComputedStyle(document.querySelector("main .rounded-card.bg-surface-deep")).backgroundColor');

    expect($surface)->toBeString()->not->toBe('rgba(0, 0, 0, 0)');

    $page->navigate(route('settings.edit'))->wait(1)
        ->assertScript('[...document.querySelectorAll("[data-settings-card]:not([data-bare]), [data-test=settings-summary] > section")].map((card) => getComputedStyle(card).backgroundColor).every((color) => color === '.json_encode($surface).')', true)
        // Profile's card is bare (P4-R21): no background and no border, only the hairline between its groups.
        ->assertScript('(() => { const card = getComputedStyle(document.querySelector("#profile [data-settings-card]")); return card.backgroundColor === "rgba(0, 0, 0, 0)" && card.borderTopWidth === "0px" && card.borderLeftWidth === "0px"; })()', true)
        ->assertScript('document.querySelectorAll("[data-settings-card][data-bare]").length', 1)
        // Each section is a heading over its cards; the summary has its three (a reader's own files among them).
        ->assertScript('[...document.querySelectorAll("[data-settings-section]")].every((section) => section.querySelector("[data-settings-card]") !== null)', true)
        ->assertScript('document.querySelectorAll("[data-test=settings-summary] > section").length', 3);
});

test('Profile and Security are separate sections of one card each, every card is as wide as its section, and no field is wider than 448px', function (int $width) {
    $page = visit(route('settings.edit'), ['viewport' => ['width' => $width, 'height' => 800]])->wait(1);

    $page->assertScript('document.querySelectorAll("#profile [data-settings-card]").length', 1)
        ->assertScript('document.querySelectorAll("#security [data-settings-card]").length', 1)
        ->assertScript('document.querySelector("#profile [data-settings-card]").closest("[data-settings-section]").id', 'profile')
        ->assertScript('[...document.querySelectorAll("[data-settings-section]")].every((section) => { const cards = [...section.querySelectorAll("[data-settings-card]")]; return cards.length > 0 && cards.every((card) => Math.round(card.getBoundingClientRect().width) === Math.round(section.getBoundingClientRect().width)); })', true)
        ->assertScript('[...document.querySelectorAll("main input[type=text], main input[type=email], main textarea")].every((field) => field.getBoundingClientRect().width <= 448)', true)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
})->with([375, 768, 1024, 1280, 1440]);
