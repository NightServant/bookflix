<?php

use App\Models\Profile;
use App\Models\User;

/*
 * Settings › Privacy switches in a real browser (A3): a click saves, says "Saved." for about three seconds and survives a reload; a save that
 * fails puts the switch back and keeps the error on screen, in the live region; the switch is a 24 × 40 pill in a 44px row.
 */

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->switch = 'document.querySelector("[data-test=personalization-setting] ui-switch")';
    $this->status = 'document.querySelector("[data-test=personalization-setting] [role=status]")';
    $this->statusText = $this->status.'.innerText.replace(/\s+/g, " ").trim()';
});

dataset('viewports', [
    'desktop' => [['viewport' => ['width' => 1440, 'height' => 900]]],
    'phone' => [['viewport' => ['width' => 375, 'height' => 667]]],
]);

test('a click on the personalization switch saves it, says Saved for a moment, and a reload keeps it off', function (array $viewport) {
    $page = visit(route('settings.edit'), $viewport)->wait(1);

    $page->script($this->switch.'.scrollIntoView({ block: "center" })');
    $page->assertScript($this->switch.'.hasAttribute("data-checked")', true)
        ->click('[data-test=personalization-setting] ui-switch')
        ->assertScript(browserUntil($this->statusText.' === "Saved."'), true)
        ->assertScript($this->switch.'.hasAttribute("data-checked")', false)
        ->assertScript($this->status.'.getAttribute("aria-live")', 'polite')
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);

    expect($this->user->refresh()->profile->personalization_enabled)->toBeFalse();

    // "Saved." goes after about three seconds; the live region stays for the next one.
    $page->wait(3.5)->assertScript($this->statusText, '')->assertScript($this->status.' !== null', true);

    $page->navigate(route('settings.edit'))->wait(1)
        ->assertScript($this->switch.'.hasAttribute("data-checked")', false);
})->with('viewports');

test('a save that fails puts the switch back on and keeps the error on screen', function (array $viewport) {
    Profile::saving(fn () => throw new RuntimeException('disk full'));

    $page = visit(route('settings.edit'), $viewport)->wait(1);

    $page->script($this->switch.'.scrollIntoView({ block: "center" })');
    $page->click('[data-test=personalization-setting] ui-switch')
        ->assertScript(browserUntil($this->statusText.' === "We could not save that. Your choice was put back."'), true)
        ->assertScript($this->switch.'.hasAttribute("data-checked")', true)
        ->assertNoAccessibilityIssues();

    // The error stays: it is not on the three-second timer.
    $page->wait(3.5)->assertScript($this->statusText, 'We could not save that. Your choice was put back.');

    expect($this->user->profile()->value('personalization_enabled'))->toBeTrue();
})->with('viewports');

test('the switch is a 24 by 40 pill in a row at least 44px tall, and the keyboard flips it', function () {
    $page = visit(route('settings.edit'), ['viewport' => ['width' => 1440, 'height' => 900]])->wait(1);

    $page->assertScript('(() => { const box = '.$this->switch.'.getBoundingClientRect(); return [box.height, box.width]; })()', [24, 40])
        ->assertScript($this->switch.'.closest("[data-flux-field]").getBoundingClientRect().height >= 44', true);

    $page->script($this->switch.'.focus()');
    $page->keys('[data-test=personalization-setting] ui-switch', 'Space')
        ->assertScript(browserUntil($this->statusText.' === "Saved."'), true);

    expect($this->user->refresh()->profile->personalization_enabled)->toBeFalse();
});

test('turning mature titles on asks for the confirmation, and ticking it saves', function () {
    $page = visit(route('settings.edit'), ['viewport' => ['width' => 1440, 'height' => 900]])->wait(1);
    $mature = '[data-test=mature-setting]';

    $page->script('document.querySelector("'.$mature.' ui-switch").scrollIntoView({ block: "center" })');
    $page->click($mature.' ui-switch')
        ->assertScript(browserUntil('document.querySelector("'.$mature.'").innerText.includes("Confirm that you are 18 or older")'), true)
        ->click($mature.' [data-flux-checkbox]')
        ->assertScript(browserUntil('document.querySelector("'.$mature.' [role=status]").innerText.trim() === "Saved."'), true)
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues();

    expect($this->user->refresh()->profile->show_mature)->toBeTrue()
        ->and($this->user->profile->adult_confirmed_at)->not->toBeNull();
});
