<?php

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Features;
use Livewire\Livewire;

/*
 * Admin settings (A6, Task 5.8): the name in a dialog, the email read-only, and the reader settings' Security section. An admin's email
 * cannot be changed from any path while signed in as that admin (P5-R4): not this page, not the reader settings' profile save, and Fortify
 * has no profile-information route to forge a request to.
 */

test('only an admin opens settings', function () {
    $this->get(route('admin.settings'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('admin.settings'))->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->get(route('admin.settings'))->assertOk()->assertSee('Settings');
});

test('the email is shown as text with no input, and the name edits in a dialog', function () {
    $admin = User::factory()->admin()->create(['name' => 'Ada Admin', 'email' => 'ada@example.test']);
    $this->actingAs($admin);

    Livewire::test('pages::admin.settings')
        ->assertSee('ada@example.test')
        ->assertDontSeeHtml('wire:model="email"')
        ->assertSeeHtml('data-modal="edit-name"')
        ->set('name', 'Ada Lovelace')->call('updateName')->assertHasNoErrors();

    expect($admin->fresh()->name)->toBe('Ada Lovelace')
        ->and($admin->fresh()->email)->toBe('ada@example.test');
});

test('the page has no email field at all', function () {
    $this->actingAs(User::factory()->admin()->create(['email' => 'ada@example.test']));

    $html = $this->get(route('admin.settings'))->assertOk()->getContent();

    expect(htmlQuery($html, '//input[@type="email" or @name="email" or contains(@*[starts-with(name(),"wire:model")],"email")]')->length)->toBe(0)
        ->and(htmlQuery($html, '//*[@data-test="admin-email"][normalize-space()="ada@example.test"]')->length)->toBe(1);
});

test('a blank or 256-character name is refused', function (string $name) {
    $admin = User::factory()->admin()->create(['name' => 'Ada Admin']);
    $this->actingAs($admin);

    Livewire::test('pages::admin.settings')->set('name', $name)->call('updateName')->assertHasErrors('name');

    expect($admin->fresh()->name)->toBe('Ada Admin');
})->with(['blank' => [''], 'too long' => [str_repeat('a', 256)]]);

test('a forged email change from an admin is refused on the settings page', function () {
    $admin = User::factory()->admin()->create(['email' => 'ada@example.test']);
    $this->actingAs($admin);

    try {
        Livewire::test('pages::admin.settings')->set('email', 'evil@example.test')->call('updateName');
    } catch (Throwable) {
        // The page has no email property to set: that is the point.
    }

    expect($admin->fresh()->email)->toBe('ada@example.test');
});

test('a forged email change from an admin is refused through the profile save of the reader settings', function () {
    $admin = User::factory()->admin()->create(['email' => 'ada@example.test']);
    $this->actingAs($admin);

    Livewire::test('pages::settings.profile')->set('email', 'evil@example.test')->call('updateProfileInformation')->assertHasErrors('email');

    expect($admin->fresh()->email)->toBe('ada@example.test')
        ->and($admin->fresh()->email_verified_at)->not->toBeNull();
});

test('Fortify has no profile-information route, so that path is closed too', function () {
    $admin = User::factory()->admin()->create(['email' => 'ada@example.test']);

    expect(Features::enabled(Features::updateProfileInformation()))->toBeFalse();

    $status = $this->actingAs($admin)->putJson('/user/profile-information', ['name' => 'X', 'email' => 'evil@example.test'])->status();

    expect($status)->toBeIn([404, 405])
        ->and($admin->fresh()->email)->toBe('ada@example.test');
});

test('the model refuses any save that changes the signed-in admin email, but a reader and the console can', function () {
    $admin = User::factory()->admin()->create(['email' => 'ada@example.test']);
    $this->actingAs($admin);

    expect(fn () => $admin->forceFill(['email' => 'new@example.test'])->save())->toThrow(ValidationException::class)
        ->and(fn () => $admin->fresh()->update(['email' => 'new@example.test']))->toThrow(ValidationException::class)
        ->and($admin->fresh()->email)->toBe('ada@example.test');

    $reader = User::factory()->create();
    $this->actingAs($reader);
    $reader->update(['email' => 'reader-new@example.test']);

    auth()->logout();
    $other = User::factory()->admin()->create();
    $other->update(['email' => 'console@example.test']);

    expect($reader->fresh()->email)->toBe('reader-new@example.test')
        ->and($other->fresh()->email)->toBe('console@example.test');
});

test('an admin is sent from the reader settings to the admin settings; a reader is not', function () {
    $this->actingAs(User::factory()->admin()->create())->get(route('settings.edit'))->assertRedirect(route('admin.settings'));
    $this->actingAs(User::factory()->admin()->create())->get(route('profile.edit'))->assertRedirect(route('admin.settings'));
    $this->actingAs(User::factory()->create())->get(route('settings.edit'))->assertOk();
});

test('the settings page has no way to change the password, as for a reader (P5-R13)', function () {
    $this->actingAs(User::factory()->admin()->create());

    $html = $this->get(route('admin.settings'))->assertOk()->getContent();

    expect(htmlQuery($html, '//input[@name="current_password" or @name="password_confirmation"]')->length)->toBe(0)
        ->and($html)->not->toContain('update-password-button');
});

test('two-factor and passkeys are the reader settings\' Security section, embedded', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.settings')->assertSeeLivewire('pages::settings.security')->assertSeeLivewire('pages::settings.summary');

    $html = $this->get(route('admin.settings'))->assertOk()->getContent();

    expect(htmlQuery($html, '//section[@id="profile"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//section[@id="security"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//form[@data-password-dialog]')->length)->toBe(1);
});
