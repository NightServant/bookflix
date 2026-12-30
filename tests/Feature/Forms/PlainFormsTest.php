<?php

use App\Models\Media;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Features;

/*
 * Every plain (non-Livewire) form (Task 6.8, the S rows of the Phase 6 form table): an invalid submission comes back to its form with the
 * message on the page, a server error ends on the readable 500 page, and a good submission says how it went. Cases another test already proves
 * are named in the Phase 6 ledger, not repeated here: signing in and registering (AuthenticationTest, RegistrationTest) and the password reset
 * redirect (PasswordResetTest).
 */

/** Sign in as the row needs: a reader, an unverified reader, or a reader halfway through the two-factor challenge. */
function plainFormActor(?string $actor): void
{
    match ($actor) {
        'reader' => test()->actingAs(User::factory()->create()),
        'unverified' => test()->actingAs(User::factory()->unverified()->create()),
        // A secret long enough for a real code check (the factory's is not); made here, so no key is written down.
        'challenge' => test()->withSession(['login.id' => User::factory()->withTwoFactor()->create([
            'two_factor_secret' => encrypt(app(TwoFactorAuthenticationProvider::class)->generateSecretKey()),
        ])->id, 'login.remember' => false]),
        default => null,
    };
}

dataset('invalid plain submissions', [
    'sign in' => [fn () => route('login'), 'login.store', null, ['email' => '', 'password' => ''], 'email'],
    'register' => [fn () => route('register'), 'register.store', null, ['name' => 'Ada', 'email' => 'not-an-email', 'password' => 'x', 'password_confirmation' => 'y'], 'email'],
    'forgot password' => [fn () => route('password.request'), 'password.email', null, ['email' => ''], 'email'],
    // A link that has expired or was never sent: the broker refuses the token before any password rule runs, under the email.
    'reset password' => [fn () => route('password.reset', ['token' => 'token', 'email' => 'ada@example.test']), 'password.update', null, ['token' => 'token', 'email' => 'ada@example.test', 'password' => 'a-new-password', 'password_confirmation' => 'a-new-password'], 'email'],
    'confirm password' => [fn () => route('password.confirm'), 'password.confirm.store', 'reader', ['password' => 'wrong'], 'password'],
    'two-factor code' => [fn () => route('two-factor.login'), 'two-factor.login.store', 'challenge', ['code' => '000000'], 'code'],
    'two-factor recovery code' => [fn () => route('two-factor.login'), 'two-factor.login.store', 'challenge', ['recovery_code' => 'not-a-code'], 'recovery_code'],
    'add to library' => [fn () => route('home'), 'library.store', 'reader', ['media_id' => 999999], 'media_id'],
    'publish application' => [fn () => route('publish'), 'publish', null, ['name' => 'Ada', 'email' => 'not-an-email'], 'email'],
]);

test('an invalid submission comes back to its form with the message on the page', function (Closure $page, string $action, ?string $actor, array $data, string $field) {
    plainFormActor($actor);

    $response = $this->from($page())->post(route($action), $data)->assertRedirect();

    // Read from the stored session as the next request will load it. (assertSessionHasErrors would start the session and leave the bag as an
    // object, which the JSON session then reads back empty on the next request: a test artifact, not what a browser sees.)
    $message = data_get(session()->get('errors'), "default.messages.{$field}.0");
    expect($message)->toBeString()->not->toBe('');

    $this->followRedirects($response)->assertOk()->assertSee($message);
})->with('invalid plain submissions');

test('a server error on a plain form ends on the readable 500 page', function (string $action, ?string $actor) {
    config(['app.debug' => false]);

    // A named middleware runs after the route's own (session, guest or auth), just before the controller, as a fault in it would.
    Route::aliasMiddleware('forced-server-error', fn () => throw new RuntimeException('forced'));
    // The route that takes the POST: "publish" names the page, and its POST has no name.
    $route = Route::getRoutes()->match(Request::create(route($action), 'POST'));
    $route->middleware('forced-server-error');
    $route->computedMiddleware = null;

    plainFormActor($actor);

    $this->post(route($action), [])->assertStatus(500)->assertSee('Something went wrong on our side')->assertDontSee('forced');
})->with([
    'sign in' => ['login.store', null],
    'register' => ['register.store', null],
    'forgot password' => ['password.email', null],
    'reset password' => ['password.update', null],
    'confirm password' => ['password.confirm.store', 'reader'],
    'two-factor' => ['two-factor.login.store', 'challenge'],
    'resend verification' => ['verification.send', 'unverified'],
    'add to library' => ['library.store', 'reader'],
    'publish application' => ['publish', null],
]);

describe('a good submission says how it went', function () {
    test('asking for a reset link shows that it was sent', function () {
        Notification::fake();
        $user = User::factory()->create();

        $response = $this->from(route('password.request'))->post(route('password.email'), ['email' => $user->email])->assertSessionHas('status');

        $this->followRedirects($response)->assertOk()->assertSee(__('passwords.sent'));
        Notification::assertSentTo($user, ResetPassword::class);
    });

    test('a new password lands on sign in with a line that says it worked', function () {
        Notification::fake();
        $user = User::factory()->create();
        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $response = $this->post(route('password.update'), [
                'token' => $notification->token, 'email' => $user->email, 'password' => 'a-new-password', 'password_confirmation' => 'a-new-password',
            ])->assertRedirect(route('login'));

            $this->followRedirects($response)->assertOk()->assertSee(__('passwords.reset'));

            return true;
        });
    });

    test('confirming the password goes on to the page that asked for it', function () {
        $this->actingAs(User::factory()->create());

        $this->withSession(['url.intended' => route('settings.edit')])
            ->post(route('password.confirm.store'), ['password' => 'password'])
            ->assertSessionHasNoErrors()->assertRedirect(route('settings.edit'))->assertSessionHas('auth.password_confirmed_at');
    });

    test('a recovery code finishes signing in', function () {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());
        plainFormActor('challenge');

        $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])->assertSessionHasNoErrors()->assertRedirect(route('home'));
        $this->assertAuthenticated();
    });

    test('resending the verification email says a new link is on its way', function () {
        Notification::fake();
        plainFormActor('unverified');

        $response = $this->from(route('verification.notice'))->post(route('verification.send'))->assertSessionHas('status', 'verification-link-sent');

        $this->followRedirects($response)->assertOk()->assertSee('A new verification link has been sent');
    });

    test('adding a story without scripts comes back with a line that names it', function () {
        $media = Media::factory()->create(['title' => 'Kindred']);
        plainFormActor('reader');

        $response = $this->from(route('home'))->post(route('library.store'), ['media_id' => $media->id])->assertRedirect(route('home'));

        $this->followRedirects($response)->assertOk()->assertSee('Kindred was added to your library.');
    });
});
