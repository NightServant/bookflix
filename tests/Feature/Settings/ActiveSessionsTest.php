<?php

use App\Models\User;
use App\Support\DeviceLabel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

/*
 * Settings › Security › Sessions (A3, P4-R6): where the account is signed in, from the database session store, and one action that signs out
 * every other session, after a recent password confirmation and with the password typed again.
 */

const MAC_CHROME = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
const IPHONE_SAFARI = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';

beforeEach(function () {
    config(['session.driver' => 'database']);
});

/** Adds a session row for the user, as the database session driver writes one. */
function sessionRow(User $user, string $id, string $agent, string $ip, int $secondsAgo = 0): void
{
    DB::table('sessions')->insert([
        'id' => $id, 'user_id' => $user->id, 'ip_address' => $ip, 'user_agent' => $agent,
        'payload' => base64_encode(serialize([])), 'last_activity' => time() - $secondsAgo,
    ]);
}

/** The Security section for a user whose sessions are this device plus `$others`, with the password confirmed `$secondsAgo` seconds ago. */
function sessionsPage(User $user, ?int $confirmedSecondsAgo = 60)
{
    test()->actingAs($user);

    if ($confirmedSecondsAgo !== null) {
        session(['auth.password_confirmed_at' => time() - $confirmedSecondsAgo]);
    }

    sessionRow($user, session()->getId(), MAC_CHROME, '203.0.113.7');

    return Livewire::test('pages::settings.security');
}

test('the list shows only this account\'s sessions, newest first', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    sessionRow($user, 'phone-session', IPHONE_SAFARI, '198.51.100.4', 7200);
    sessionRow($other, 'someone-else', 'Mozilla/5.0 (X11; Linux x86_64) Firefox/133.0', '192.0.2.99');

    $page = sessionsPage($user);

    expect($page->get('sessions'))->toHaveCount(2)
        ->and(collect($page->get('sessions'))->pluck('label')->all())->toBe(['Chrome on Mac', 'Safari on iPhone']);

    $page->assertSee('203.0.113.7')->assertSee('198.51.100.4')->assertSee('Last active 2 hours ago')
        ->assertDontSee('192.0.2.99')->assertDontSee('Firefox on Linux');
});

test('the current session is marked This device and the others are not', function () {
    $user = User::factory()->create();
    sessionRow($user, 'phone-session', IPHONE_SAFARI, '198.51.100.4', 60);

    $html = sessionsPage($user)->html();

    expect(htmlQuery($html, '//*[@data-test="session-row"]')->length)->toBe(2)
        ->and(htmlQuery($html, '//*[@data-test="session-row"][1]//*[@data-test="this-device"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-test="session-row"][2]//*[@data-test="this-device"]')->length)->toBe(0)
        ->and(htmlQuery($html, '//*[@data-test="sign-out-other-sessions-button"]')->length)->toBe(1);
});

test('signing out other sessions keeps this one, deletes the rest of this account\'s, and replaces the remember-me token', function () {
    $user = User::factory()->create(['password' => Hash::make('password'), 'remember_token' => 'old-remember-token']);
    $other = User::factory()->create();
    sessionRow($user, 'phone-session', IPHONE_SAFARI, '198.51.100.4', 60);
    sessionRow($user, 'tablet-session', IPHONE_SAFARI, '198.51.100.5', 120);
    sessionRow($other, 'someone-else', MAC_CHROME, '192.0.2.99');

    sessionsPage($user)
        ->call('signOutOtherSessions', 'password')
        ->assertHasNoErrors()
        ->assertSet('sessionsStatus', 'Signed out of 2 other sessions.')
        ->assertSee('Signed out of 2 other sessions.')
        ->assertDispatched('modal-close', name: 'sign-out-sessions')
        ->assertSee('Only this device is signed in.');

    expect(DB::table('sessions')->where('user_id', $user->id)->pluck('id')->all())->toBe([session()->getId()])
        ->and(DB::table('sessions')->where('id', 'someone-else')->exists())->toBeTrue()
        ->and($user->refresh()->getRememberToken())->not->toBe('old-remember-token')
        ->and(Hash::check('password', $user->password))->toBeTrue();
});

test('one other session reads in the singular', function () {
    $user = User::factory()->create(['password' => Hash::make('password')]);
    sessionRow($user, 'phone-session', IPHONE_SAFARI, '198.51.100.4', 60);

    sessionsPage($user)->set('sessionsPassword', 'password')->call('signOutOtherSessions')
        ->assertSet('sessionsStatus', 'Signed out of 1 other session.');
});

test('a wrong password changes nothing and shows the error', function () {
    $user = User::factory()->create(['password' => Hash::make('password'), 'remember_token' => 'old-remember-token']);
    sessionRow($user, 'phone-session', IPHONE_SAFARI, '198.51.100.4', 60);

    sessionsPage($user)
        ->call('signOutOtherSessions', 'wrong-password')
        ->assertHasErrors(['sessionsPassword' => 'current_password'])
        ->assertSet('sessionsPassword', '')
        ->assertSet('sessionsStatus', '');

    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(2)
        ->and($user->refresh()->getRememberToken())->toBe('old-remember-token');
});

test('it is refused without a recent confirmation, and asks for one', function (?int $confirmedSecondsAgo) {
    $user = User::factory()->create(['password' => Hash::make('password')]);
    sessionRow($user, 'phone-session', IPHONE_SAFARI, '198.51.100.4', 60);

    sessionsPage($user, $confirmedSecondsAgo)
        ->call('signOutOtherSessions', 'password')
        ->assertDispatched('password-confirmation-required')
        ->assertHasNoErrors()
        ->assertSet('sessionsStatus', '');

    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(2);
})->with(['never confirmed' => [null], 'confirmed too long ago' => [10801]]);

test('the sign-out button goes through the password gate and the dialog asks for the password', function () {
    $user = User::factory()->create();
    sessionRow($user, 'phone-session', IPHONE_SAFARI, '198.51.100.4', 60);

    $html = sessionsPage($user)->html();

    expect($html)->toContain("\$store.passwordGate.run(() => \$flux.modal('sign-out-sessions').show())")
        ->and(htmlQuery($html, '//*[@data-modal="sign-out-sessions"]//input[@type="password"][@autocomplete="current-password"]')->length)->toBe(1);
});

test('with only this device signed in there is nothing to sign out', function () {
    $html = sessionsPage(User::factory()->create())->html();

    expect(htmlQuery($html, '//*[@data-test="sign-out-other-sessions-button"]')->length)->toBe(0)
        ->and($html)->toContain('Only this device is signed in.');
});

test('with sessions kept outside the database the group is left out', function () {
    config(['session.driver' => 'array']);

    Livewire::actingAs(User::factory()->create())->test('pages::settings.security')
        ->assertSet('sessions', null)->assertDontSee('Sign out other sessions');
});

test('device labels', function (?string $agent, string $label, bool $mobile) {
    expect(DeviceLabel::fromUserAgent($agent))->toBe($label)
        ->and(DeviceLabel::isMobile($agent))->toBe($mobile);
})->with([
    'Chrome on a Mac' => [MAC_CHROME, 'Chrome on Mac', false],
    'Safari on an iPhone' => [IPHONE_SAFARI, 'Safari on iPhone', true],
    'Edge on Windows' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0', 'Edge on Windows', false],
    'Opera on Android' => ['Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36 OPR/85.0.0.0', 'Opera on Android', true],
    'Firefox on Linux' => ['Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0', 'Firefox on Linux', false],
    'Safari on an iPad' => ['Mozilla/5.0 (iPad; CPU OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1', 'Safari on iPad', true],
    'an unknown agent' => ['curl/8.5.0', 'Browser on device', false],
    'no agent' => [null, 'Browser on device', false],
]);
