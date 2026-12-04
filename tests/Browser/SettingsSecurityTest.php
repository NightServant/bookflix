<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/*
 * Settings › Security in a real browser (A3, D2-18): the actions that weaken sign-in ask for the password in a dialog when it has not been
 * confirmed in the last three hours, then run. A wrong password and too many tries say so in the dialog; Escape closes it and gives focus back;
 * changing the password has its own dialog. The sign-in here never confirmed the password, so the first action always asks.
 */

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->user->forceFill([
        'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
        'two_factor_recovery_codes' => encrypt(json_encode(['aaaa-bbbb'])),
        'two_factor_confirmed_at' => now(),
    ])->save();
    $this->actingAs($this->user);

    $this->dialogOpen = 'document.querySelector("dialog[data-modal=confirm-password]").open';
    $this->error = 'document.querySelector("[data-test=confirm-password-error]")';
    $this->input = 'document.querySelector("input[data-test=confirm-password-input]")';
    $this->turnOff = '[data-test=disable-two-factor-button]';
});

dataset('viewports', [
    'desktop' => [['viewport' => ['width' => 1280, 'height' => 800]]],
    'phone' => [['viewport' => ['width' => 375, 'height' => 667]]],
]);

/** Opens the settings page at the Security section. */
function securityPage(array $viewport)
{
    $page = visit(route('settings.edit'), $viewport)->wait(1);
    $page->script('document.getElementById("security").scrollIntoView()');

    return $page;
}

test('turning two-factor off asks for the password; Escape closes the dialog and gives focus back', function (array $viewport) {
    $page = securityPage($viewport);

    $page->click($this->turnOff)
        ->assertScript(browserUntil($this->dialogOpen), true)
        ->assertScript(browserUntil('document.activeElement === '.$this->input), true)
        ->assertSee('Confirm your password to continue')
        ->assertNoAccessibilityIssues()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);

    $page->keys($this->turnOff, 'Escape');
    $page->assertScript(browserUntil('! '.$this->dialogOpen), true)
        ->assertScript(browserUntil('document.activeElement === document.querySelector("'.$this->turnOff.'")'), true);

    expect($this->user->refresh()->two_factor_secret)->not->toBeNull();
})->with('viewports');

test('a wrong password says so and the dialog stays; the right one closes it and turns two-factor off', function (array $viewport) {
    $page = securityPage($viewport);

    $page->click($this->turnOff)->assertScript(browserUntil($this->dialogOpen), true)
        ->type('input[data-test=confirm-password-input]', 'not-the-password')
        ->click('[data-test=confirm-password-submit]')
        ->assertScript(browserUntil($this->error.'.innerText.trim() === "That password is not right." && ! document.querySelector("[data-test=confirm-password-submit]").disabled'), true)
        ->wait(0.3)
        ->assertScript($this->error.'.getAttribute("role")', 'alert')
        ->assertScript($this->dialogOpen, true)
        ->assertNoAccessibilityIssues();

    expect($this->user->refresh()->two_factor_secret)->not->toBeNull();

    $page->clear('input[data-test=confirm-password-input]')
        ->type('input[data-test=confirm-password-input]', 'password')
        ->click('[data-test=confirm-password-submit]')
        ->assertScript(browserUntil('! '.$this->dialogOpen), true)
        ->assertScript(browserUntil('document.querySelector("[data-test=enable-two-factor-button]") !== null'), true)
        ->assertSee('Two-factor sign-in is off.')
        ->assertNoJavaScriptErrors();

    expect($this->user->refresh()->two_factor_secret)->toBeNull();
})->with('viewports');

test('once confirmed, the next action runs without asking, and the recovery codes show', function () {
    $page = securityPage(['viewport' => ['width' => 1280, 'height' => 800]]);

    $page->click('[data-test=show-recovery-codes]')->assertScript(browserUntil($this->dialogOpen), true)
        ->type('input[data-test=confirm-password-input]', 'password')
        ->click('[data-test=confirm-password-submit]')
        ->assertScript(browserUntil('! '.$this->dialogOpen), true)
        ->assertScript(browserUntil('document.body.innerText.includes("aaaa-bbbb")'), true)
        ->click('[data-test=hide-recovery-codes]')
        ->assertScript(browserUntil('! document.body.innerText.includes("aaaa-bbbb")'), true)
        ->click('[data-test=show-recovery-codes]')
        ->assertScript(browserUntil('document.body.innerText.includes("aaaa-bbbb")'), true)
        ->assertScript($this->dialogOpen, false);
});

test('too many wrong passwords say to wait a minute', function () {
    $page = securityPage(['viewport' => ['width' => 1280, 'height' => 800]]);

    // Use up the confirm limit from the page itself, as a person trying password after password would.
    $page->script('(async () => { const form = document.querySelector("[data-password-dialog]"); for (let i = 0; i < 6; i++) { const body = new FormData(form); body.set("password", "wrong"); await fetch(form.action, { method: "POST", body, headers: { Accept: "application/json" } }); } })()');

    $page->click($this->turnOff)->assertScript(browserUntil($this->dialogOpen), true)
        ->type('input[data-test=confirm-password-input]', 'password')
        ->click('[data-test=confirm-password-submit]')
        ->assertScript(browserUntil($this->error.'.innerText.trim() === "Too many attempts. Try again in a minute."'), true)
        ->assertScript($this->dialogOpen, true);

    expect($this->user->refresh()->two_factor_secret)->not->toBeNull();
});

test('turning two-factor on asks for the password first, then opens the setup with its QR code', function () {
    $this->user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();

    $page = securityPage(['viewport' => ['width' => 1280, 'height' => 800]]);

    $page->click('[data-test=enable-two-factor-button]')->assertScript(browserUntil($this->dialogOpen), true)
        ->assertScript('document.querySelector("dialog[data-modal=two-factor-setup-modal]").open', false)
        ->type('input[data-test=confirm-password-input]', 'password')
        ->click('[data-test=confirm-password-submit]')
        ->assertScript(browserUntil('document.querySelector("dialog[data-modal=two-factor-setup-modal]").open'), true)
        ->assertScript(browserUntil('document.querySelector("dialog[data-modal=two-factor-setup-modal] svg") !== null'), true)
        ->assertNoJavaScriptErrors();
});

test('changing the password opens its own dialog, and Save closes it', function (array $viewport) {
    $page = securityPage($viewport);

    $page->click('[data-test=change-password-button]')
        ->assertScript(browserUntil('document.querySelector("dialog[data-modal=change-password]").open'), true)
        ->assertNoAccessibilityIssues()
        ->type('dialog[data-modal=change-password] input[autocomplete=current-password]', 'password')
        ->type('dialog[data-modal=change-password] input[wire\\:model=password]', 'a-new-long-password')
        ->type('dialog[data-modal=change-password] input[wire\\:model=password_confirmation]', 'a-new-long-password')
        ->click('[data-test=update-password-button]')
        ->assertScript(browserUntil('! document.querySelector("dialog[data-modal=change-password]").open'), true)
        ->assertSee('Password updated.')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);

    expect(Hash::check('a-new-long-password', $this->user->refresh()->password))->toBeTrue();
})->with('viewports');

test('adding a passkey asks for the password before the browser is asked for one', function () {
    $page = securityPage(['viewport' => ['width' => 1280, 'height' => 800]]);

    $page->assertScript('Boolean(window.Passkeys?.isSupported())', true)
        ->click('[data-test=add-passkey-button]')
        ->assertScript(browserUntil('document.querySelector("[data-test=register-passkey-button]") !== null'), true);

    // Count what reaches the browser's passkey prompt: nothing until the password is confirmed.
    $page->script('window.__passkeyPrompts = 0; navigator.credentials.create = (...args) => { window.__passkeyPrompts++; return Promise.reject(new DOMException("cancelled", "NotAllowedError")); }; true');

    $page->click('[data-test=register-passkey-button]')
        ->assertScript(browserUntil($this->dialogOpen), true)
        ->assertScript('window.__passkeyPrompts', 0)
        ->type('input[data-test=confirm-password-input]', 'password')
        ->click('[data-test=confirm-password-submit]')
        ->assertScript(browserUntil('window.__passkeyPrompts === 1'), true);
});

test('signing out other sessions asks for the password, then the others leave the list', function (array $viewport) {
    config(['session.driver' => 'database']);
    DB::table('sessions')->insert([
        'id' => 'phone-session', 'user_id' => $this->user->id, 'ip_address' => '198.51.100.4',
        'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1',
        'payload' => base64_encode(serialize([])), 'last_activity' => time() - 3600,
    ]);

    $page = securityPage($viewport);
    $page->script('document.querySelector("[data-test=sign-out-other-sessions-button]").scrollIntoView({ block: "center" })');

    $page->assertSee('Safari on iPhone')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->click('[data-test=sign-out-other-sessions-button]')
        ->assertScript(browserUntil($this->dialogOpen), true)
        ->type('input[data-test=confirm-password-input]', 'password')
        ->click('[data-test=confirm-password-submit]')
        ->assertScript(browserUntil('document.querySelector("dialog[data-modal=sign-out-sessions]").open'), true)
        // Audit once the confirm dialog has gone and this one has finished fading in (at rest it is white on the dialog surface).
        ->assertScript(browserUntil('! '.$this->dialogOpen), true)
        ->wait(0.5)
        ->assertNoAccessibilityIssues()
        ->type('input[data-test=sessions-password-input]', 'password')
        ->click('[data-test=confirm-sign-out-sessions-button]')
        ->assertScript(browserUntil('document.querySelector("[data-test=sessions-status]").innerText.trim() === "Signed out of 1 other session."'), true)
        ->assertScript('document.querySelector("dialog[data-modal=sign-out-sessions]").open', false)
        ->assertDontSee('Safari on iPhone')
        ->wait(0.5) // the dialog fades out after it closes; audit the page once it has gone
        ->assertNoAccessibilityIssues()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);

    expect(DB::table('sessions')->where('id', 'phone-session')->exists())->toBeFalse();
})->with('viewports');
