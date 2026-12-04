<?php

use App\Models\Media;
use App\Models\User;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

use function Livewire\on;

/*
 * A Livewire form that fails on the server (Task 6.7, P6-R7, P6-R8): one readable toast, never Livewire's raw error modal. The action is
 * made to throw through Livewire's `call` hook, which runs in this process because the browser server does (the other browser tests rely
 * on it for `actingAs`). 403 and 429 get their own sentence; 419 is left to Livewire's own "page expired" prompt.
 */

const SERVER_ERROR_TOAST = 'Something went wrong on our side. Your changes were not saved. Try again in a moment.';

/** Make every call of `$method` throw `$error` before the action runs. */
function failCall(string $method, Throwable $error): void
{
    on('call', function ($component, string $called) use ($method, $error) {
        if ($called === $method) {
            throw $error;
        }
    });
}

dataset('livewire forms', [
    'profile information' => ['settings.edit', 'reader', null, 'updateProfileInformation'],
    'reading profile' => ['settings.edit', 'reader', null, 'updateReadingProfile'],
    'reading preferences' => ['settings.edit', 'reader', null, 'save'],
    'new collection' => ['collections.index', 'reader', null, 'create'],
    'review' => ['stories.show', 'reader', null, 'save'],
    'admin name' => ['admin.settings', 'admin', '[data-test=edit-name-button]', 'updateName'],
    'media edit' => ['admin.media.edit', 'admin', null, 'save'],
]);

test('a server error on a Livewire form shows a readable toast, never the raw error modal', function (string $route, string $actor, ?string $open, string $method) {
    // The story page's reviews refresh outside reviews on first view; nothing here may reach a real host.
    Http::fake();
    $this->actingAs($actor === 'admin' ? User::factory()->admin()->create() : User::factory()->create());

    $params = match ($route) {
        'stories.show' => ['slug' => fullMedia()->slug, 'tab' => 'reviews'],
        'admin.media.edit' => ['media' => Media::factory()->create()],
        default => [],
    };

    failCall($method, new RuntimeException('forced'));

    $page = visit(route($route, $params, false), ['viewport' => ['width' => 1280, 'height' => 800]])->wait(1);

    if ($open !== null) {
        $page->click($open)->wait(1);
        // Opening the dialog is a Livewire call too; only the form's own action is made to fail.
    }

    if ($route === 'stories.show') {
        // The reviews load when they scroll into view.
        scrolledThrough($page);
        $page->type('#review-body', 'Something to send');
    } elseif ($route === 'collections.index') {
        $page->type('#collection-name', 'Something to send');
    }

    $page->click('form[wire\\:submit="'.$method.'"] [type=submit]')->wait(1.5)
        ->assertSee(SERVER_ERROR_TOAST)
        ->assertScript('document.getElementById("livewire-error") === null', true);
})->with('livewire forms');

test('a refused action and a rate limit each say what happened', function (Throwable $error, string $message) {
    $this->actingAs(User::factory()->create());
    failCall('updateProfileInformation', $error);

    visit(route('settings.edit', absolute: false), ['viewport' => ['width' => 1280, 'height' => 800]])->wait(1)
        ->click('[data-test=update-profile-button]')->wait(1.5)
        ->assertSee($message)
        ->assertDontSee(SERVER_ERROR_TOAST)
        ->assertScript('document.getElementById("livewire-error") === null', true);
})->with([
    'forbidden' => [fn () => new AccessDeniedHttpException, 'You are not allowed to do that.'],
    'rate limited' => [fn () => new ThrottleRequestsException, 'Too many attempts. Wait a minute and try again.'],
]);

test('an expired page keeps Livewire\'s own prompt and adds no toast', function () {
    $this->actingAs(User::factory()->create());
    failCall('updateProfileInformation', new TokenMismatchException);

    visit(route('settings.edit', absolute: false), ['viewport' => ['width' => 1280, 'height' => 800]])->wait(1)
        ->click('[data-test=update-profile-button]')->wait(1.5)
        ->assertDontSee(SERVER_ERROR_TOAST)
        ->assertDontSee('You are not allowed to do that.')
        ->assertScript('document.getElementById("livewire-error") === null', true);
});
