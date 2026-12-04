<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Features;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);
    Features::passkeys([
        'confirmPassword' => true,
    ]);
});

test('the security section is on the settings page', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('settings.edit'));

    $response->assertOk();

    $response->assertSee('id="security"', false);
    $response->assertSee('Passkeys');
    $response->assertSee('No passkeys yet');
    $response->assertSee('Two-Factor Authentication');
    $response->assertSee('Turn on two-factor');
});

test('the settings page no longer demands the password to load: the security actions ask for it instead', function () {
    $this->actingAs(User::factory()->create())->get(route('settings.edit'))->assertOk();
    $this->get(route('security.edit'))->assertRedirect('/settings#security');
});

test('the security section renders without two factor when the feature is disabled', function () {
    config(['fortify.features' => []]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('settings.edit'))
        ->assertOk()
        ->assertSee('Use a long, random password')
        ->assertDontSee('Sign in with your fingerprint, face or device PIN')
        ->assertDontSee('Add a passkey to sign in without a password')
        ->assertDontSee('Two-Factor Authentication');
});

test('two factor authentication disabled when confirmation abandoned between requests', function () {
    $user = User::factory()->create();

    $user->forceFill([
        'two_factor_secret' => encrypt('test-secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['code1', 'code2'])),
        'two_factor_confirmed_at' => null,
    ])->save();

    $this->actingAs($user);

    $component = Livewire::test('pages::settings.security');

    $component->assertSet('twoFactorEnabled', false);

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'two_factor_secret' => null,
        'two_factor_recovery_codes' => null,
    ]);
});

test('password can be updated', function () {
    $user = User::factory()->create([
        'password' => Hash::make('password'),
    ]);

    $this->actingAs($user);

    $response = Livewire::test('pages::settings.security')
        ->set('current_password', 'password')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('updatePassword');

    $response->assertHasNoErrors();

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
});

test('correct password must be provided to update password', function () {
    $user = User::factory()->create([
        'password' => Hash::make('password'),
    ]);

    $this->actingAs($user);

    $response = Livewire::test('pages::settings.security')
        ->set('current_password', 'wrong-password')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('updatePassword');

    $response->assertHasErrors(['current_password']);
});

/*
 * The password check (A3, D2-18): the settings page is no longer behind password.confirm, so each action that weakens sign-in checks for a
 * confirmation in the last `auth.password_timeout` seconds itself, and asks for one (the `password-confirmation-required` event) when there is
 * none. Recovery codes and the setup secret never reach the page until then.
 */

/** A reader with two-factor sign-in on, and one recovery code. */
function userWithTwoFactor(): User
{
    $user = User::factory()->create();

    $user->forceFill([
        'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
        'two_factor_recovery_codes' => encrypt(json_encode(['aaaa-bbbb'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    return $user;
}

/** A Livewire test of a security component, with the password confirmed `$secondsAgo` seconds ago, or never. */
function securityComponent(User $user, string $component, ?int $secondsAgo = null): Testable
{
    test()->actingAs($user);

    if ($secondsAgo !== null) {
        test()->withSession(['auth.password_confirmed_at' => time() - $secondsAgo]);
        session(['auth.password_confirmed_at' => time() - $secondsAgo]);
    }

    // The setup dialog is mounted by the Security section with whether the code must be confirmed.
    return Livewire::test($component, $component === 'pages::settings.two-factor-setup-modal' ? ['requiresConfirmation' => true] : []);
}

test('the page no longer demands the password to load, and the recovery codes and setup secret are not in it', function () {
    $html = $this->actingAs(userWithTwoFactor())->get(route('settings.edit'))->assertOk()->getContent();

    expect($html)->not->toContain('aaaa-bbbb')->not->toContain('JBSWY3DPEHPK3PXP')
        ->and(htmlQuery($html, '//*[@data-test="show-recovery-codes"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-test="disable-two-factor-button"]')->length)->toBe(1);
});

test('security actions do nothing without a confirmation, and ask for one', function (string $component, string $method, Closure $unchanged) {
    $user = userWithTwoFactor();
    $passkey = $user->passkeys()->create(['name' => 'Laptop', 'credential_id' => 'credential-1', 'credential' => []]);

    $page = securityComponent($user, $component);

    if ($method === 'deletePasskey') {
        $page->call('confirmDelete', $passkey->id);
    }

    $page->call($method)->assertDispatched('password-confirmation-required');

    $unchanged($user->refresh(), $page);
})->with([
    'turning two-factor off' => ['pages::settings.security', 'disable', fn (User $user) => expect($user->two_factor_secret)->not->toBeNull()],
    'removing a passkey' => ['pages::settings.security', 'deletePasskey', fn (User $user) => expect($user->passkeys()->count())->toBe(1)],
    'starting two-factor setup' => ['pages::settings.two-factor-setup-modal', 'startTwoFactorSetup', fn (User $user, $page) => $page->assertSet('qrCodeSvg', '')->assertSet('manualSetupKey', '')],
    'confirming two-factor setup' => ['pages::settings.two-factor-setup-modal', 'confirmTwoFactor', fn (User $user, $page) => $page->assertHasNoErrors()->assertNotDispatched('two-factor-enabled')],
    'new recovery codes' => ['pages::settings.two-factor.recovery-codes', 'regenerateRecoveryCodes', fn (User $user, $page) => expect(json_decode(decrypt($user->two_factor_recovery_codes), true))->toBe(['aaaa-bbbb'])],
    'showing the recovery codes' => ['pages::settings.two-factor.recovery-codes', 'showCodes', fn (User $user, $page) => $page->assertSet('recoveryCodes', [])->assertSet('shown', false)->assertDontSee('aaaa-bbbb')],
]);

test('with a fresh confirmation the same actions run', function () {
    $user = userWithTwoFactor();
    $passkey = $user->passkeys()->create(['name' => 'Laptop', 'credential_id' => 'credential-1', 'credential' => []]);

    securityComponent($user, 'pages::settings.two-factor.recovery-codes', 60)
        ->call('showCodes')->assertNotDispatched('password-confirmation-required')->assertSet('shown', true)->assertSee('aaaa-bbbb')
        ->call('hideCodes')->assertSet('recoveryCodes', [])->assertDontSee('aaaa-bbbb')
        ->call('regenerateRecoveryCodes')->assertSet('shown', true);

    expect(json_decode(decrypt($user->refresh()->two_factor_recovery_codes), true))->not->toBe(['aaaa-bbbb']);

    securityComponent($user, 'pages::settings.security', 60)
        ->call('confirmDelete', $passkey->id)->call('deletePasskey')->assertNotDispatched('password-confirmation-required')
        ->call('disable')->assertSet('twoFactorEnabled', false);

    expect($user->refresh()->two_factor_secret)->toBeNull()->and($user->passkeys()->count())->toBe(0);

    securityComponent($user, 'pages::settings.two-factor-setup-modal', 60)
        ->call('startTwoFactorSetup')->assertNotDispatched('password-confirmation-required')
        ->assertNotSet('qrCodeSvg', '')->assertNotSet('manualSetupKey', '');
});

test('a confirmation older than the password timeout is stale', function () {
    $user = userWithTwoFactor();

    securityComponent($user, 'pages::settings.security', (int) config('auth.password_timeout') + 1)
        ->call('disable')->assertDispatched('password-confirmation-required');

    expect($user->refresh()->two_factor_secret)->not->toBeNull();
});

test('the password endpoint answers JSON: a wrong password is a 422, the right one a 201 that the status then reports', function () {
    $user = User::factory()->create(['password' => Hash::make('password')]);

    $this->actingAs($user)->getJson(route('password.confirmation'))->assertOk()->assertExactJson(['confirmed' => false]);

    $this->postJson(route('password.confirm.store'), ['password' => 'wrong'])->assertUnprocessable()->assertJsonValidationErrors('password');
    $this->getJson(route('password.confirmation'))->assertExactJson(['confirmed' => false]);

    $this->postJson(route('password.confirm.store'), ['password' => 'password'])->assertCreated();

    expect(session('auth.password_confirmed_at'))->toBeInt();
    $this->getJson(route('password.confirmation'))->assertExactJson(['confirmed' => true]);
});

test('the password dialog is on the page with the security section, and its buttons go through the gate', function () {
    $html = $this->actingAs(userWithTwoFactor())->get(route('settings.edit'))->getContent();

    expect(htmlQuery($html, '//form[@data-password-dialog][@action="'.route('password.confirm.store').'"][@data-status-url="'.route('password.confirmation').'"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//form[@data-password-dialog]//input[@name="_token"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-test="confirm-password-input"]//self::input[@type="password"] | //input[@data-test="confirm-password-input"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-test="confirm-password-submit"]')->length)->toBe(1)
        ->and($html)->toContain('Confirm your password to continue')
        ->toContain('$store.passwordGate.run(() => $wire.disable())')
        ->toContain('$store.passwordGate.run(() => $wire.showCodes())')
        ->toContain('$store.passwordGate.run(() => $wire.deletePasskey())');

    // Two-factor off: the setup button goes through the gate too.
    $html = $this->actingAs(User::factory()->create())->get(route('settings.edit'))->getContent();
    expect($html)->toContain("\$store.passwordGate.run(() => { \$flux.modal('two-factor-setup-modal').show(); \$wire.\$dispatch('start-two-factor-setup'); })");
});

test('an account without the security section has no password dialog', function () {
    $html = $this->actingAs(User::factory()->unverified()->create())->get(route('settings.edit'))->getContent();

    expect(htmlQuery($html, '//form[@data-password-dialog]')->length)->toBe(0);
});

test('an admin keeps the security section with the dialog', function () {
    $html = $this->actingAs(User::factory()->admin()->create())->get(route('settings.edit'))->getContent();

    expect(htmlQuery($html, '//section[@id="security"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//form[@data-password-dialog]')->length)->toBe(1);
});

test('changing the password happens in its own dialog, which closes when it is saved', function () {
    $user = User::factory()->create(['password' => Hash::make('password')]);
    $html = $this->actingAs($user)->get(route('settings.edit'))->getContent();

    expect(htmlQuery($html, '//*[@data-test="change-password-button"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-flux-modal]//*[@data-test="update-password-button"]')->length)->toBe(1);

    Livewire::test('pages::settings.security')
        ->set('current_password', 'password')->set('password', 'new-password')->set('password_confirmation', 'new-password')
        ->call('updatePassword')
        ->assertHasNoErrors()
        ->assertDispatched('modal-close', name: 'change-password')
        ->assertSet('current_password', '');

    Livewire::test('pages::settings.security')
        ->set('current_password', 'wrong')->set('password', 'other-password')->set('password_confirmation', 'other-password')
        ->call('updatePassword')
        ->assertHasErrors('current_password')
        ->assertNotDispatched('modal-close')
        ->call('resetPasswordForm')
        ->assertHasNoErrors()
        ->assertSet('password', '');
});
